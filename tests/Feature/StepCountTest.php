<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as OutboundRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Zekini\GoogleSignIn\GoogleSignInServiceProvider;
use Zekini\StepCounts\Outcome;
use Zekini\StepCounts\StepCount;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

/*
 * Who gets through signing in and getting started, as totals with nobody in them (standards docs/step-counts.md).
 */

/** @return array<string, string> step => worked/refused/failed */
function countedSteps(): array
{
    return DB::table('step_counts')
        ->orderBy('id')
        ->get()
        ->mapWithKeys(static fn(object $row): array => [$row->step => "{$row->worked}/{$row->refused}/{$row->failed}"])
        ->all();
}

/** The package registers Fleet SSO only where a client id is set as the app boots, which a test has not. */
function stepsWithFleetSso(): void
{
    config([
        'fleet-sso.issuer' => 'https://sso.test',
        'fleet-sso.client_id' => 'client-1',
        'fleet-sso.client_secret' => 'secret',
    ]);
    Http::fake(['sso.test/*' => Http::response([])]);
    new GoogleSignInServiceProvider(app())->boot();
    Route::getRoutes()->refreshNameLookups();
}

/** Somebody invited as a viewer, who may still open an organisation of their own. */
function stepsViewer(string $suffix, ?string $email = null): User
{
    ['organisation' => $organisation, 'user' => $user] = tenantUser($suffix);
    $user->organisations()->updateExistingPivot($organisation->getKey(), ['role' => 'viewer']);
    $user->forceFill(['email' => $email ?? $user->email])->save();

    return $user;
}

it('counts the sign-in page once for a browser', function (): void {
    get('/login')->assertOk();
    get('/login')->assertOk();

    expect(countedSteps())->toBe(['sign_in_page' => '1/0/0']);
});

it('does not count the silent check that the sign-in page makes by itself', function (): void {
    stepsWithFleetSso();

    get('/login')->assertRedirect('/auth/sso?silent=1');
    get('/auth/sso?silent=1')->assertRedirect();

    expect(countedSteps())->toBe([]);
});

it('counts going to Fleet SSO, and a return that was refused', function (): void {
    stepsWithFleetSso();

    get('/auth/sso')->assertRedirect();
    get('/auth/sso/callback?state=another')->assertRedirect('/login');

    expect(countedSteps())->toBe(['sso_start' => '1/0/0', 'sso_back' => '0/1/0']);
});

it('counts a new organisation, and an invitation that does not exist as refused', function (): void {
    actingAs(stepsViewer('steps'));

    postJson('/api/v1/organisations', ['name' => 'First one'])->assertCreated();
    postJson('/api/v1/invitations/nosuchtoken/accept')->assertNotFound();

    expect(countedSteps())->toBe(['organisation' => '1/0/0', 'invitation' => '0/1/0']);
});

it('counts nobody who still has to sign in, no API token and none of our own staff', function (): void {
    postJson('/api/v1/organisations', ['name' => 'Nobody'])->assertForbidden();

    actingAs(stepsViewer('steps-token'))
        ->withToken('integration')
        ->postJson('/api/v1/organisations', ['name' => 'By a machine'])
        ->assertCreated();
    test()->flushHeaders();

    actingAs(stepsViewer('steps-ours', 'somebody@zekini.co.za'))
        ->postJson('/api/v1/organisations', ['name' => 'Ours'])
        ->assertCreated();

    expect(countedSteps())->toBe([]);
});

it('sends a whole day to Pulse with every step in order', function (): void {
    config([
        'services.pulse.api_base' => 'https://pulse.test',
        'step-counts.pulse' => ['client_id' => 'steps-client', 'client_secret' => 'steps-secret'],
    ]);
    Http::fake([
        'pulse.test/oauth/token' => Http::response(['access_token' => 'machine-token']),
        'pulse.test/*' => Http::response([], 202),
    ]);
    $this->travel(-1)->days();
    StepCount::add('sign_in_page', Outcome::Worked);
    $this->travelBack();

    artisan('steps:send')->expectsOutputToContain('Sent ')->assertSuccessful();

    Http::assertSent(
        static fn(OutboundRequest $request): bool => (
            str_ends_with($request->url(), '/step-totals')
            && array_column($request->data()['steps'], 'step') === [
                'sign_in_page',
                'sso_start',
                'sso_back',
                'terms',
                'organisation',
                'invitation',
            ]
        ),
    );
});

it('sends the totals every night and mails the report', function (): void {
    $commands = implode("\n", array_map(
        static fn($event): string => (string) $event->command,
        app(Schedule::class)->events(),
    ));

    expect(substr_count($commands, 'steps:send'))
        ->toBe(1)
        ->and(substr_count($commands, 'steps:report --mail'))
        ->toBe(1);
});
