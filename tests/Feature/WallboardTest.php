<?php

declare(strict_types=1);

use App\Factories\UserWriteFactory;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Wallboard\WallboardMeasures;
use Illuminate\Support\Facades\Event;
use Zekini\Auth\Enums\TermsAcceptanceSource;
use Zekini\Wallboard\Push\Events\MeasureChanged;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\withHeaders;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    resetTenant();
});

function wallboardMember(Organisation $organisation, string $role): User
{
    $users = app(UserWriteFactory::class);
    $user = $users->create([
        'name' => 'Member ' . $role,
        'email' => 'member-' . $role . '-' . uniqid() . '@example.test',
        'password' => 'password',
    ]);
    $users->attachToOrganisation($user, $organisation, $role);
    $users->acceptTerms($user, TermsAcceptanceSource::Register);

    return $user;
}

/** A saved dashboard with one tile per named measure, made through the package's own routes as the signed-in user. */
function wallboardDashboard(string ...$measures): string
{
    $dashboardId = postJson('/api/v1/wallboard/dashboards', ['name' => 'Office wall'])
        ->assertCreated()
        ->json('data.id');
    $entries = [];

    foreach ($measures as $index => $measure) {
        $paneId = postJson('/api/v1/wallboard/panes', [
            'name' => $measure,
            'settings' => ['type' => 'number', 'data' => ['measure' => $measure]],
        ])
            ->assertCreated()
            ->json('data.id');

        $entries[] = ['pane' => $paneId, 'layout' => ['x' => $index * 3, 'y' => 0, 'w' => 3, 'h' => 2]];
    }

    putJson("/api/v1/wallboard/dashboards/{$dashboardId}/entries", ['entries' => $entries, 'version' => 1])->assertOk();

    return $dashboardId;
}

function wallboardShareToken(string $dashboardId, array $options = []): string
{
    $url = postJson("/api/v1/wallboard/dashboards/{$dashboardId}/share", $options)->assertCreated()->json('url');

    return explode('#', $url)[1];
}

it('offers an admin every measure and the editor', function (): void {
    ['user' => $admin] = tenantUser('wall-admin');
    actingAs($admin);

    $keys = getJson('/api/v1/wallboard/registry')->assertOk()->json('data.measures.*.key');

    expect($keys)->toContain(WallboardMeasures::PROPERTIES, WallboardMeasures::ACTIVE_LEASES)->toHaveCount(7);

    getJson('/api/v1/wallboard-values')
        ->assertOk()
        ->assertJsonPath('meta.can_view', true)
        ->assertJsonPath('meta.can_edit', true)
        ->assertJsonPath('meta.measures.properties.label', 'Properties');
});

it('lets a property manager see the figures but not arrange a dashboard', function (): void {
    ['organisation' => $organisation] = tenantUser('wall-manager');
    actingAs(wallboardMember($organisation, 'property_manager'));

    getJson('/api/v1/wallboard-values')
        ->assertOk()
        ->assertJsonPath('meta.can_view', true)
        ->assertJsonPath('meta.can_edit', false)
        ->assertJsonPath('data.properties.value', 0);

    postJson('/api/v1/wallboard/dashboards', ['name' => 'Mine'])->assertForbidden();
});

it('shows organisation-wide figures to nobody who works on single properties', function (string $role): void {
    ['organisation' => $organisation] = tenantUser('wall-' . $role);
    actingAs(wallboardMember($organisation, $role));

    getJson('/api/v1/wallboard/registry')->assertOk()->assertJsonPath('data.measures', []);
    getJson('/api/v1/wallboard-values')->assertOk()->assertJsonPath('meta.can_view', false)->assertJsonPath('data', []);
    postJson('/api/v1/wallboard/dashboards', ['name' => 'Mine'])->assertForbidden();
})->with(['contractor', 'cleaner', 'assessor', 'viewer']);

it('refuses a visitor who is not signed in', function (): void {
    getJson('/api/v1/wallboard/dashboards')->assertUnauthorized();
    getJson('/api/v1/wallboard-values')->assertUnauthorized();
});

it('counts only the signed-in organisation', function (): void {
    ['user' => $other] = tenantUser('wall-other');
    actingAs($other);
    postJson('/api/v1/properties', propertyPayload('Other house'))->assertCreated();
    getJson('/api/v1/wallboard-values')->assertOk()->assertJsonPath('data.properties.value', 1);

    resetTenant();
    ['user' => $admin] = tenantUser('wall-own');
    actingAs($admin);

    getJson('/api/v1/wallboard-values')->assertOk()->assertJsonPath('data.properties.value', 0);
});

it('hides one organisation\'s dashboard from another organisation\'s admin', function (): void {
    ['user' => $owner] = tenantUser('wall-owner');
    actingAs($owner);
    $dashboardId = wallboardDashboard(WallboardMeasures::PROPERTIES);
    putJson("/api/v1/wallboard/dashboards/{$dashboardId}", [
        'name' => 'Office wall',
        'visibility' => 'global',
        'display' => [],
        'version' => 2,
    ])->assertOk();

    resetTenant();
    ['user' => $stranger] = tenantUser('wall-stranger');
    actingAs($stranger);

    getJson('/api/v1/wallboard/dashboards')->assertOk()->assertJsonPath('data', []);
    getJson("/api/v1/wallboard/dashboards/{$dashboardId}")->assertNotFound();
});

it('pushes a figure to the dashboards that show it when a record behind it is saved', function (): void {
    ['user' => $admin] = tenantUser('wall-push');
    actingAs($admin);
    $dashboardId = wallboardDashboard(WallboardMeasures::PROPERTIES);

    Event::fake([MeasureChanged::class]);

    postJson('/api/v1/properties', propertyPayload())->assertCreated();

    Event::assertDispatched(
        MeasureChanged::class,
        static fn(MeasureChanged $event): bool => (
            $event->dashboardId === $dashboardId
            && $event->measure === WallboardMeasures::PROPERTIES
            && $event->value === 1
        ),
    );
});

it('pushes nothing for a figure no dashboard shows', function (): void {
    ['user' => $admin] = tenantUser('wall-quiet');
    actingAs($admin);
    wallboardDashboard(WallboardMeasures::ACTIVE_LEASES);

    Event::fake([MeasureChanged::class]);

    postJson('/api/v1/properties', propertyPayload())->assertCreated();

    Event::assertNotDispatched(MeasureChanged::class);
});

it('gives a share link the figures of its own dashboard and nothing else', function (): void {
    ['user' => $admin] = tenantUser('wall-share');
    actingAs($admin);
    postJson('/api/v1/properties', propertyPayload())->assertCreated();
    $token = wallboardShareToken(wallboardDashboard(WallboardMeasures::PROPERTIES));

    app('auth')->forgetGuards();
    resetTenant();

    $answer = withHeaders(['X-Share-Token' => $token])->getJson('/api/v1/wallboard-values/shared')->assertOk();

    expect($answer->json('data'))->toHaveKeys([WallboardMeasures::PROPERTIES])->toHaveCount(1);
    expect($answer->json('data.properties.value'))->toBe(1);
    expect($answer->json('meta.measures.properties.unit'))->toBe('properties');
    expect($answer->headers->get('Cache-Control'))->toContain('no-store');
});

it('gives no figures without a live share link', function (): void {
    ['user' => $admin] = tenantUser('wall-revoked');
    actingAs($admin);
    $dashboardId = wallboardDashboard(WallboardMeasures::PROPERTIES);
    $token = wallboardShareToken($dashboardId);
    $this->deleteJson("/api/v1/wallboard/dashboards/{$dashboardId}/share")->assertNoContent();

    app('auth')->forgetGuards();
    resetTenant();

    getJson('/api/v1/wallboard-values/shared')->assertNotFound();
    withHeaders(['X-Share-Token' => 'not-a-token'])->getJson('/api/v1/wallboard-values/shared')->assertNotFound();
    withHeaders(['X-Share-Token' => $token])->getJson('/api/v1/wallboard-values/shared')->assertNotFound();
});

it('keeps a passcode link\'s figures behind the passcode', function (): void {
    ['user' => $admin] = tenantUser('wall-passcode');
    actingAs($admin);
    $token = wallboardShareToken(wallboardDashboard(WallboardMeasures::PROPERTIES), ['passcode' => 'open-sesame']);

    app('auth')->forgetGuards();
    resetTenant();

    withHeaders(['X-Share-Token' => $token])->getJson('/api/v1/wallboard-values/shared')->assertStatus(428);
    withHeaders(['X-Share-Token' => $token, 'X-Share-Passcode' => 'wrong'])
        ->getJson('/api/v1/wallboard-values/shared')
        ->assertStatus(428);
    withHeaders(['X-Share-Token' => $token, 'X-Share-Passcode' => 'open-sesame'])->getJson(
        '/api/v1/wallboard-values/shared',
    )->assertOk();
});

it('stops showing a share link its figures once its owner may no longer see them', function (): void {
    ['user' => $admin, 'organisation' => $organisation] = tenantUser('wall-demoted');
    actingAs($admin);
    $token = wallboardShareToken(wallboardDashboard(WallboardMeasures::PROPERTIES));
    $admin->organisations()->updateExistingPivot($organisation->id, ['role' => 'viewer']);

    app('auth')->forgetGuards();
    resetTenant();

    withHeaders(['X-Share-Token' => $token])
        ->getJson('/api/v1/wallboard-values/shared')
        ->assertOk()
        ->assertJsonPath('data', []);
});

it('lets only a viewer of the dashboard listen to its figures', function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'key',
        'broadcasting.connections.reverb.secret' => 'secret',
        'broadcasting.connections.reverb.app_id' => 'app',
    ]);
    // The channels were declared on the test broadcaster at boot; declare them on Reverb, as production does.
    require base_path('vendor/zekini/wallboard/routes/channels.php');

    ['user' => $owner] = tenantUser('wall-listener');
    actingAs($owner);
    $dashboardId = wallboardDashboard(WallboardMeasures::PROPERTIES);
    $channel = "private-wallboard.dashboard.{$dashboardId}.measure.properties";

    postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => $channel])->assertOk();

    resetTenant();
    ['user' => $stranger] = tenantUser('wall-eavesdropper');
    actingAs($stranger);

    postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => $channel])->assertForbidden();
});

it('serves the wall page to a screen that is not signed in, and tells the browser where the socket is', function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'browser-key',
        'broadcasting.connections.reverb.options.host' => 'propertytrail.test',
    ]);

    $this->get('/wall')->assertOk()->assertSee('"realtime":{"key":"browser-key"', false);

    config(['broadcasting.default' => 'null']);

    $this->get('/wall')->assertOk()->assertSee('"realtime":null', false);
});

it('answers figures only to a screen that has its seat on a link with a screen cap', function (): void {
    ['user' => $admin] = tenantUser('wall-gate');
    actingAs($admin);
    $token = wallboardShareToken(wallboardDashboard(WallboardMeasures::PROPERTIES), ['max_viewers' => 1]);
    app('auth')->forgetGuards();
    resetTenant();

    $link = ['X-Share-Token' => $token];
    $first = ['REMOTE_ADDR' => '198.51.100.10'];

    $this->withServerVariables($first)->getJson('/api/v1/wallboard-values/shared', $link)->assertStatus(423);
    $channel = $this
        ->withServerVariables($first)
        ->getJson('/api/v1/wallboard/shared', $link)
        ->assertOk()
        ->json('data.channel');
    $this->withServerVariables($first)->getJson('/api/v1/wallboard-values/shared', $link)->assertOk();
    $this
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.11'])
        ->getJson('/api/v1/wallboard-values/shared', $link)
        ->assertStatus(423);

    expect($channel)->toBeString()->not->toBe('');
});

it('names no live channel to a passcode link before its passcode', function (): void {
    ['user' => $admin] = tenantUser('wall-gate');
    actingAs($admin);
    $token = wallboardShareToken(wallboardDashboard(WallboardMeasures::PROPERTIES), ['passcode' => 'open-sesame']);
    app('auth')->forgetGuards();
    resetTenant();

    $link = ['X-Share-Token' => $token];

    $locked = $this->getJson('/api/v1/wallboard/shared', $link)->assertStatus(428);
    $channel = $this
        ->getJson('/api/v1/wallboard/shared', $link + ['X-Share-Passcode' => 'open-sesame'])
        ->assertOk()
        ->json('data.channel');

    expect($channel)->toBeString()->not->toBe('')->and($locked->getContent())->not->toContain($channel);
});
