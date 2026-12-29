<?php

declare(strict_types=1);

use App\Contracts\Adapters\StorageAdapterInterface;
use App\Enums\OrganisationRole;
use App\Models\Organisation;
use App\Models\Property;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganisation;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use Tests\Support\Attacker\PropertyTrailVictim;
use Tests\Support\FakeStorageAdapter;
use Zekini\BreakInCheck\QuietRoom;
use Zekini\BreakInCheck\ReviewedLists;
use Zekini\BreakInCheck\RouteRunner;

// PTR-88: every API route and the public report link, asked by the wrong people (standards docs/multi-tenant.md 2).
// Run it with `composer test:attacker`. PropertyTrail serves no AI tool, so there are routes only.

pest()->group('attacker');

uses(RefreshDatabase::class);

beforeEach(function (): void {
    QuietRoom::prepare();
    $stored = new FakeStorageAdapter();
    app()->instance(StorageAdapterInterface::class, $stored);

    // A real request starts with no organisation and its own session. Here one process makes them all, and the
    // repositories keep the one CurrentOrganisation they were built with, so it is emptied and not replaced.
    // Each call gets a copy of the stored files: undoing a call puts its rows back, but not a file it removed.
    Event::listen(RouteMatched::class, static function () use ($stored): void {
        app()->instance(StorageAdapterInterface::class, clone $stored);
        app(CurrentOrganisation::class)->clear();
        app('session')->driver()->flush();
    });
});

/** @return array<string, Route> every operation that answers with an organisation's data, read from the router */
function attackedOperations(string $pattern = 'api/*'): array
{
    $operations = [];

    foreach (Router::getRoutes()->getRoutes() as $route) {
        if (!Str::is([$pattern, 'r/{token}'], $route->uri())) {
            continue;
        }

        foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
            $operations["{$method} /{$route->uri()}"] = $route;
        }
    }

    ksort($operations);

    return $operations;
}

/** What an answer says without its version 2 envelope, which differs from one call to the next. */
function withoutEnvelope(string $body): mixed
{
    $read = json_decode($body, true);

    return is_array($read) ? array_diff_key($read, ['meta' => true]) : $body;
}

it('notices a planted leak, write and leak in a download', function (): void {
    $victim = new PropertyTrailVictim();
    $outsider = PropertyTrailVictim::person(
        PropertyTrailVictim::organisation('Other'),
        OrganisationRole::Admin,
        'outsider',
    );
    $property = $victim->property->id;
    $forgotten = static fn() => Property::query()->allOrganisations();
    Router::middleware(['api', 'auth:sanctum'])->group(static function () use ($forgotten, $property): void {
        Router::get('api/planted/leak', static fn() => $forgotten()->get());
        Router::get('api/planted/download', static fn() => response()->streamDownload(static function () use (
            $forgotten,
        ): void {
            echo $forgotten()->pluck('name')->implode("\n");
        }, 'planted.csv'));
        Router::post('api/planted/write', static function () use ($forgotten, $property): array {
            $forgotten()->whereKey($property)->update(['name' => 'Taken']);

            return [];
        });
        Router::get('api/planted/scoped', static fn() => Property::query()->get());
    });
    $victim->remember([]);

    $report = new RouteRunner($victim, function (Authenticatable $person): ?array {
        $this->actingAs($person);

        return null;
    })->run(
        array_diff_key(attackedOperations('api/planted/*'), ['GET /r/{token}' => true]),
        'planted',
        $outsider,
        [
            $victim->owner,
        ],
    );

    expect($report->letIn)
        ->toBe([
            'planted: GET /api/planted/download' => 'shown',
            'planted: GET /api/planted/leak' => 'shown',
            'planted: POST /api/planted/write' => 'changed',
        ])
        ->and($report->notProven)
        ->toBe([]);
});

it('lets no wrong person in, and nothing new goes unproven', function (string $who): void {
    $victim = new PropertyTrailVictim();
    $home = $victim->organisation;
    $other = PropertyTrailVictim::organisation('Other');
    $person = static fn(Organisation $organisation, OrganisationRole $role): User => PropertyTrailVictim::person(
        $organisation,
        $role,
        'attacker',
    );

    $attacker = match ($who) {
        'other organisation' => $person($other, OrganisationRole::PropertyManager),
        'admin of another organisation', 'key of another organisation' => $person($other, OrganisationRole::Admin),
        'colleague without access' => $person($home, OrganisationRole::PropertyManager),
        // Removed from the organisation, with the assignment to its property left behind.
        'former member' => tap($person($home, OrganisationRole::PropertyManager), static function (User $user) use (
            $victim,
        ): void {
            PropertyTrailVictim::assign($user, $victim->property, OrganisationRole::PropertyManager);
            $user->organisations()->detach();
        }),
        'read-only member' => tap(
            $person($home, OrganisationRole::Viewer),
            static fn(User $user) => PropertyTrailVictim::assign($user, $victim->property, OrganisationRole::Viewer),
        ),
        // These never sign in. The person only stands in for them, so that a refusal is held against the owner's answer:
        // nobody at all, and whoever holds the photo link of another tenancy.
        'nobody', 'tenant next door', 'tenant elsewhere' => $person($other, OrganisationRole::Viewer),
    };

    // Every token is made here: one made during a call would read as a change.
    $headers = [];

    if ($who === 'tenant next door' || $who === 'tenant elsewhere') {
        PropertyTrailVictim::tenancy($who === 'tenant next door' ? $home : $other, 'attacker-capture-token');
        $headers = ['X-Capture-Token' => 'attacker-capture-token'];
    } elseif ($who === 'key of another organisation') {
        $headers = ['Authorization' => 'Bearer ' . $attacker->createToken('attacker')->plainTextToken];
    }

    $signsIn = !in_array($who, ['key of another organisation', 'nobody', 'tenant elsewhere', 'tenant next door'], true);
    $signIn = function (Authenticatable $user) use ($headers, $home, $signsIn, $victim): array {
        // Everybody asks for the victim's organisation by name.
        $asked = ['X-Organisation-Id' => (string) $home->id];

        if ($user === $victim->linkHolder) {
            return [...$asked, ...PropertyTrailVictim::linkHeaders()];
        }

        if ($user === $victim->owner || $signsIn) {
            $this->actingAs($user);

            return $asked;
        }

        return [...$asked, ...$headers];
    };

    $insider = in_array($who, ['colleague without access', 'read-only member', 'tenant next door'], true);
    $victim->remember($insider ? [$attacker] : []);

    $operations = attackedOperations();
    $report = new RouteRunner($victim, $signIn, says: withoutEnvelope(...))->run($operations, $who, $attacker, [
        $victim->owner,
        $victim->linkHolder,
    ]);
    $reads = array_map(static fn(string $read): string => "{$who}: {$read}", $insider ? $report->takeReads() : []);
    sort($reads);

    $report->write();
    $folder = getenv('ATTACKER_REPORT');

    if (is_string($folder) && $folder !== '') {
        file_put_contents("{$folder}/reads-" . Str::slug($who) . '.json', (string) json_encode($reads));
    }

    QuietRoom::stopWhenNarrowed();

    $lists = new ReviewedLists(base_path('tests/Support/Attacker'));
    $reviewed = array_values(array_filter($lists->read('reads'), static fn(mixed $call): bool => str_starts_with(
        (string) $call,
        "{$who}: ",
    )));

    expect($report->tried)
        ->toBe(count($operations))
        ->and($lists->problems($report))
        ->toBe([])
        ->and($reads)
        ->toBe($reviewed);
})->with([
    'admin of another organisation',
    'colleague without access',
    'former member',
    'key of another organisation',
    'nobody',
    'other organisation',
    'read-only member',
    'tenant elsewhere',
    'tenant next door',
]);
