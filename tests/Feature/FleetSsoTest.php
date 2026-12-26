<?php

declare(strict_types=1);

use App\Models\Property;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Zekini\GoogleSignIn\GoogleSignInServiceProvider;
use Zekini\GoogleSignIn\Sso\FleetSso;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

/*
 * PropertyTrail's side of Fleet SSO (PTR-74). The package decides nothing at all until a client id is set, so each
 * test switches it on and lets the package register its routes, middleware and listeners again.
 */
beforeEach(function (): void {
    resetTenant();
    config([
        'fleet-sso.issuer' => 'https://sso.test',
        'fleet-sso.client_id' => 'client-1',
        'fleet-sso.client_secret' => 'secret',
    ]);
    new GoogleSignInServiceProvider(app())->boot();
    Route::getRoutes()->refreshNameLookups();
    ssoPolicy();
});

/** What Fleet SSO answers from now on, as if the last answer had gone stale. */
function ssoPolicy(array $policy = [], array $more = []): void
{
    Http::swap(new Factory());
    Http::fake([
        ...$more,
        'sso.test/api/sessions/*' => Http::response(['active' => true]),
        'sso.test/api/policy' => Http::response(
            $policy
            + [
                'sso_required_domains' => [],
                'connected_domains' => [],
                'disabled_emails' => [],
                'paused_emails' => [],
                'disabled_subjects' => [],
                'paused_subjects' => [],
            ],
        ),
    ]);
    Cache::forget('fleet-sso:policy:fresh');
}

/** One whole sign-in: out to Fleet SSO and back with a code. */
function signInWithSso(string $email, string $subject = 'sub-1', bool $verified = true): TestResponse
{
    parse_str((string) parse_url((string) get('/auth/sso')->headers->get('Location'), PHP_URL_QUERY), $query);

    $claims = json_encode([
        'iss' => 'https://sso.test',
        'aud' => 'client-1',
        'exp' => time() + 60,
        'nonce' => $query['nonce'],
        'sub' => $subject,
        'sid' => 'sid-1',
        'email' => $email,
        'email_verified' => $verified,
        'name' => 'Jo Person',
    ], JSON_THROW_ON_ERROR);
    $token = 'h.' . rtrim(strtr(base64_encode($claims), '+/', '-_'), '=') . '.s';
    ssoPolicy(more: ['sso.test/oauth/token' => Http::response(['id_token' => $token])]);

    return get('/auth/sso/callback?' . http_build_query(['code' => 'c', 'state' => $query['state']]));
}

it('offers SSO on the sign-in page beside the other ways in', function (): void {
    $this->withSession(['fleet_sso_silent_tried' => true]);

    get('/login')->assertOk()->assertSee('"ssoEnabled":true', false)->assertSee('"ssoSession":false', false);
});

it('opens an account for a new person with only an organisation of their own', function (): void {
    ['organisation' => $colleagues, 'user' => $colleague] = tenantUser('sso-colleague');
    $colleague->forceFill(['email' => 'boss@acme.example'])->save();

    signInWithSso('new@acme.example')->assertRedirect('/app');

    $user = User::query()->where('email', 'new@acme.example')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->getAttribute('sso_subject'))->toBe('sub-1');
    expect($user->organisations()->count())->toBe(1);
    expect($user->roleIn($colleagues))->toBeNull();
});

it('signs an existing person in to their own account and leaves their role alone', function (): void {
    ['organisation' => $organisation, 'user' => $user] = tenantUser('sso-existing');
    $user->forceFill(['email_verified_at' => now()])->save();
    $user->organisations()->updateExistingPivot($organisation->getKey(), ['role' => 'viewer']);
    $password = $user->getAttribute('password');

    signInWithSso($user->email)->assertRedirect('/app');

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->roleIn($organisation))->toBe('viewer');
    expect($user->getAttribute('password'))->toBe($password);
    expect(User::query()->count())->toBe(1);
});

it('finds a linked person again after their address changed', function (): void {
    ['user' => $user] = tenantUser('sso-renamed');
    $user->forceFill(['sso_subject' => 'sub-1'])->save();

    signInWithSso('another@acme.example')->assertRedirect('/app');

    $this->assertAuthenticatedAs($user);
});

it('ends what a stranger who registered the address first could still use auth-rule:unverified-join', function (): void {
    ['user' => $user] = tenantUser('sso-squatted');
    $user->forceFill(['email_verified_at' => null])->save();
    $user->createToken('stranger');
    DB::table('sessions')->insert([
        'id' => 'stranger',
        'user_id' => $user->getKey(),
        'payload' => '',
        'last_activity' => time(),
    ]);
    $password = $user->getAttribute('password');

    signInWithSso($user->email)->assertRedirect('/app');

    $user->refresh();
    expect($user->getAttribute('password'))->not->toBe($password);
    expect($user->getAttribute('email_verified_at'))->not->toBeNull();
    expect($user->tokens()->count())->toBe(0);
    expect(DB::table('sessions')->where('id', 'stranger')->exists())->toBeFalse();
});

it('refuses an address Fleet SSO has not verified', function (): void {
    ['user' => $user] = tenantUser('sso-unverified');

    signInWithSso($user->email, verified: false)->assertRedirect('/login');

    $this->assertGuest();
    expect($user->refresh()->getAttribute('sso_subject'))->toBeNull();
});

it('asks no second code after SSO, because the company has', function (): void {
    ['user' => $user] = tenantUser('sso-two-factor');
    $user->forceFill([
        'sso_subject' => 'sub-1',
        'two_factor_secret' => 'secret',
        'two_factor_recovery_codes' => '[]',
        'two_factor_confirmed_at' => now(),
    ])->save();

    signInWithSso($user->email)->assertRedirect('/app')->assertSessionHas('two_factor_verified', true);

    $this->assertAuthenticatedAs($user);
});

it('signs out at Fleet SSO too', function (): void {
    ['user' => $user] = tenantUser('sso-sign-out');
    $user->forceFill(['email_verified_at' => now()])->save();
    signInWithSso($user->email);

    get('/app')->assertSee('"ssoSession":true', false);
    $location = (string) $this->post('/auth/sso/logout')->assertRedirect()->headers->get('Location');

    expect($location)->toStartWith('https://sso.test/oidc/logout?');
    $this->assertGuest();
    get('/login')->assertOk();
});

it('ends the web session of a removed person, on pages and on API calls auth-rule:deactivated-signed-out', function (string $path): void {
    ['user' => $user] = tenantUser('sso-session');
    ssoPolicy(['disabled_emails' => [$user->email]]);

    $this->actingAs($user, 'web')->withHeader('Origin', 'http://localhost')->getJson($path)->assertUnauthorized();

    $this->assertGuest('web');
})->with(['/app', '/api/v1/properties', '/api/v1/auth/user']);

it('refuses a removed person a password sign-in', function (): void {
    ['user' => $user] = tenantUser('sso-password');
    $login = ['email' => $user->email, 'password' => 'password'];
    ssoPolicy(['disabled_emails' => [$user->email]]);

    postJson('/api/v1/auth/login', $login)->assertJsonValidationErrorFor('email');
    $this->assertGuest();

    ssoPolicy();
    postJson('/api/v1/auth/login', $login)->assertOk();
});

it('refuses a removed person a Google sign-in', function (): void {
    ['user' => $user] = tenantUser('sso-google');
    $user->forceFill(['email_verified_at' => now(), 'google_id' => 'google-123'])->save();
    ssoPolicy(['disabled_emails' => [$user->email]]);
    fakeGoogleUser($user->email);

    get('/auth/google/callback')->assertRedirect('/login');

    $this->assertGuest();
});

it('refuses a removed person whose linked Google address is another one', function (): void {
    ['user' => $user] = tenantUser('sso-google-other');
    $user->forceFill(['email_verified_at' => now(), 'google_id' => 'google-123'])->save();
    ssoPolicy(['disabled_emails' => [$user->email]]);
    fakeGoogleUser('private@example.net');

    get('/auth/google/callback')->assertRedirect('/login');

    $this->assertGuest();
});

it('asks for the second code after Google although an SSO sign-in left its mark', function (): void {
    ['user' => $user] = tenantUser('sso-google-mark');
    $user->forceFill([
        'email_verified_at' => now(),
        'google_id' => 'google-123',
        'two_factor_secret' => 'secret',
        'two_factor_recovery_codes' => '[]',
        'two_factor_confirmed_at' => now(),
    ])->save();
    fakeGoogleUser($user->email);

    $this->withSession([FleetSso::SESSION_KEY => ['sid' => 'sid-1', 'email' => $user->email]])->get(
        '/auth/google/callback',
    )->assertRedirect('/app?auth_error=google_two_factor');

    $this->assertGuest();
});

// These repeat zekini/auth's work without its checks: no code to turn two-factor off, no password to change the email.
it('answers none of the routes Fortify brings', function (string $method, string $path): void {
    ['user' => $user] = tenantUser('fortify-routes');

    $status = $this->actingAs($user)->json($method, $path)->status();

    expect($status)->toBeIn([404, 405]);
})->with([
    ['DELETE', '/user/two-factor-authentication'],
    ['POST',   '/user/two-factor-recovery-codes'],
    ['PUT',    '/user/profile-information'],
    ['PUT',    '/user/password'],
    ['POST',   '/forgot-password'],
    ['POST',   '/reset-password'],
]);

it('refuses, then deletes, the API tokens of a removed person and keeps their data auth-rule:deactivated-signed-out', function (): void {
    ['organisation' => $organisation, 'user' => $user] = tenantUser('sso-token');
    $token = $user->createToken('integration')->plainTextToken;
    $this->actingAs($user)->postJson('/api/v1/properties', propertyPayload())->assertCreated();
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/properties')->assertOk();
    app('auth')->forgetGuards();
    ssoPolicy(['disabled_emails' => [$user->email]]);

    $this->withToken($token)->getJson('/api/v1/properties')->assertUnauthorized();
    $this->artisan('fleet-sso:enforce')->assertSuccessful();

    expect($user->tokens()->count())->toBe(0);
    expect(User::query()->whereKey($user->getKey())->exists())->toBeTrue();
    expect($user->roleIn($organisation))->toBe('admin');
    expect(Property::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('finds a removed person whose address here is not the one at Fleet SSO', function (): void {
    ['user' => $user] = tenantUser('sso-other-address');
    $user->forceFill(['sso_subject' => 'sub-9'])->save();
    $user->createToken('integration');
    ssoPolicy(['disabled_emails' => ['work@acme.example'], 'disabled_subjects' => ['sub-9']]);

    $this->artisan('fleet-sso:enforce')->assertSuccessful();

    expect($user->tokens()->count())->toBe(0);
});

it('pauses nobody for never having used SSO', function (): void {
    ['user' => $user] = tenantUser('sso-never');
    ssoPolicy(['connected_domains' => ['example.test']]);

    $this->artisan('fleet-sso:link-accounts')->assertSuccessful();

    expect(DB::table('fleet_sso_unlinked_accounts')->count())->toBe(0);
    $this->actingAs($user)->get('/app')->assertOk();
});

it('runs the removal on the schedule', function (): void {
    $commands = array_map(static fn($event): string => (string) $event->command, app(Schedule::class)->events());

    expect(implode("\n", $commands))->toContain('fleet-sso:enforce');
});
