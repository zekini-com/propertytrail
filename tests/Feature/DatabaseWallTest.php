<?php

declare(strict_types=1);

use App\Contracts\Adapters\StorageAdapterInterface;
use App\Enums\OrganisationRole;
use App\Models\Organisation;
use App\Models\OrganisationInvitation;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganisation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\Attacker\PropertyTrailVictim;
use Tests\Support\FakeStorageAdapter;
use Zekini\DatabaseWall\DatabaseWall;
use Zekini\DatabaseWall\Testing\WallCheck;

/*
 | PTR-93: PostgreSQL itself refuses another organisation's rows (standards docs/database-wall.md). Every test here
 | runs as the restricted role: Sail's own login is a superuser and skips every rule.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app()->instance(StorageAdapterInterface::class, new FakeStorageAdapter());
    resetTenant();
});

function walledPerson(string $name, ?Organisation $organisation = null): User
{
    return PropertyTrailVictim::person(
        $organisation ?? PropertyTrailVictim::organisation($name),
        OrganisationRole::Admin,
        $name,
    );
}

/** Holds plain queries in the test itself to this person, as a request of theirs would be. */
function holdTestTo(User $user): DatabaseWall
{
    $wall = WallCheck::raise();
    $wall->beginRequest();
    test()->actingAs($user);

    return $wall;
}

it('has a decision for every table and view', function (): void {
    expect(WallCheck::problems())->toBe([]);
});

it('ships switched off and only reports', function (): void {
    expect(config('database_wall.enabled'))->toBeFalse();

    $this->artisan('ops:database-wall')->assertSuccessful();
})->skip(fn(): bool => (bool) env('DB_WALL_ENABLED', false), 'this run has the wall up');

it('shows a person nothing of another organisation in any table when a query forgets its filter', function (): void {
    $victim = new PropertyTrailVictim();
    $ours = walledPerson('ours');
    $open = array_filter(WallCheck::rows());
    holdTestTo($ours);

    expect(array_filter(WallCheck::rows()))
        ->toBe(['organisation_user' => 1, 'organisations' => 1])
        ->and(DB::table('organisations')->where('id', $victim->organisation->id)->exists())
        ->toBeFalse()
        // The victim really has rows of these kinds, so nothing seen means refused.
        ->and(array_keys($open))
        ->toContain(
            'audit_logs',
            'capture_links',
            'evidence_records',
            'inspections',
            'leases',
            'properties',
            'property_user',
            'signing_tokens',
            'wallboard_dashboard_entries',
            'wallboard_dashboards',
            'wallboard_pairings',
            'wallboard_panes',
        );
});

it('shows a member every row of their own organisation', function (): void {
    $victim = new PropertyTrailVictim();
    $open = WallCheck::rows();
    holdTestTo($victim->owner);

    expect(WallCheck::rows())->toBe($open);
});

it('refuses writes to another organisation, and moving a row there', function (): void {
    $victim = new PropertyTrailVictim();
    $ours = walledPerson('ours');
    $organisation = $ours->organisationIds()->first();
    app(CurrentOrganisation::class)->set($organisation);
    $site = DB::table('sites')->insertGetId([
        'name' => 'Ours',
        'organisation_id' => $organisation,
        'site_type' => 'multi_unit',
    ]);
    holdTestTo($ours);

    expect(DB::table('properties')->where('id', $victim->property->id)->update(['name' => 'Taken']))
        ->toBe(0)
        ->and(DB::table('leases')->delete())
        ->toBe(0)
        ->and(static fn() => DB::transaction(static fn() => DB::table('sites')
            ->where('id', $site)
            ->update(['organisation_id' => $victim->organisation->id])))
        ->toThrow(QueryException::class, 'row-level security');

    // The rollback above took the role back; the wall puts it on again before the next query.
    expect(DB::table('sites')->pluck('id')->all())->toBe([$site]);
});

it('shows a person in two organisations both, and one in none no organisation', function (): void {
    $victim = new PropertyTrailVictim();
    $both = walledPerson('both');
    $both->organisations()->attach($victim->organisation, ['role' => OrganisationRole::Viewer->value]);
    $wall = holdTestTo($both);

    expect(DB::table('organisations')->count())->toBe(2);

    $wall->endRequest();
    holdTestTo(User::factory()->create());

    expect(DB::table('organisations')->count())->toBe(0)->and(DB::table('properties')->count())->toBe(0);
});

it('holds a signed-in route and leaves a public one open', function (): void {
    new PropertyTrailVictim();
    $ours = walledPerson('ours');
    WallCheck::raise();
    $count = static fn(): array => ['organisations' => DB::table('organisations')->count()];
    Route::middleware(['api', 'auth:sanctum'])->get('api/planted/held', $count);
    Route::middleware(['api'])->get('api/planted/public', $count);

    $this->actingAs($ours)->getJson('/api/planted/held')->assertExactJson(['organisations' => 1]);
    $this->getJson('/api/planted/public')->assertExactJson(['organisations' => 2]);
});

it('opens a tenant\'s link for somebody signed in to another organisation', function (): void {
    new PropertyTrailVictim();
    $ours = walledPerson('ours');
    WallCheck::raise();

    $this->actingAs($ours)->withHeaders(PropertyTrailVictim::linkHeaders())->getJson('/api/v1/capture')->assertOk();
    $this->getJson('/api/v1/sign/victim-signing-token')->assertOk();
    $this->get('/r/victim-report-token')->assertOk();
    $this->getJson('/api/v1/wallboard-values/shared')->assertOk();
});

it('lets a held person open an organisation and join one by invitation', function (): void {
    $victim = new PropertyTrailVictim();
    $newcomer = User::factory()->create();
    $newcomer->forceFill(['email_verified_at' => now()])->save();
    $token = 'walledinvitationtoken';
    OrganisationInvitation::query()->forceCreate([
        'email' => $newcomer->email,
        'expires_at' => now()->addDay(),
        'invited_by' => $victim->owner->id,
        'organisation_id' => $victim->organisation->id,
        'role' => OrganisationRole::Viewer->value,
        'token_hash' => hash('sha256', $token),
    ]);
    WallCheck::raise();

    $this
        ->actingAs($newcomer)
        ->postJson("/api/v1/invitations/{$token}/accept")
        ->assertOk()
        ->assertJsonPath('data.id', $victim->organisation->id);
    $this->postJson('/api/v1/organisations', ['name' => 'Newly opened'])->assertCreated();
    $this->getJson('/api/v1/organisations')->assertOk()->assertJsonCount(2, 'data');
});
