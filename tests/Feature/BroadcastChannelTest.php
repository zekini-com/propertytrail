<?php

declare(strict_types=1);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    resetTenant();
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'key',
        'broadcasting.connections.reverb.secret' => 'secret',
        'broadcasting.connections.reverb.app_id' => 'app',
    ]);

    // The channels were declared on the test broadcaster at boot; declare them on Reverb, as production does.
    require base_path('routes/channels.php');
});

it('lets a member listen to their own organisation and nobody else', function (): void {
    ['user' => $user, 'organisation' => $organisation] = tenantUser('channel-member');
    ['organisation' => $other] = tenantUser('channel-stranger');

    actingAs($user);

    postJson('/api/broadcasting/auth', [
        'socket_id' => '1.1',
        'channel_name' => 'private-organisation.' . $organisation->id,
    ])->assertOk();

    postJson('/api/broadcasting/auth', [
        'socket_id' => '1.1',
        'channel_name' => 'private-organisation.' . $other->id,
    ])->assertForbidden();
});

it('refuses a visitor who is not signed in', function (): void {
    postJson('/api/broadcasting/auth', [
        'socket_id' => '1.1',
        'channel_name' => 'private-organisation.1',
    ])->assertUnauthorized();
});

it('never accepts a connection from any origin or an event from a browser', function (): void {
    $app = config('reverb.apps.apps.0');

    expect($app['allowed_origins'])->not->toContain('*');
    expect($app['accept_client_events_from'])->toBe('none');
    expect(config('reverb.servers.reverb.host'))->toBe('127.0.0.1');
});
