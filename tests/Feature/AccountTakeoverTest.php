<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Zekini\Auth\Http\Middleware\EnforceTwoFactorOnApiSession;
use Zekini\Auth\Services\TrustedDeviceGuard;

use function Pest\Laravel\actingAs;

/*
 * The account-takeover rules (standards docs/authentication.md section 4.2). The fleet scan reads the `auth-rule:` tag
 * in a test's name. The other two rules are proved in GoogleSignInTest and FleetSsoTest.
 */

uses(RefreshDatabase::class);

beforeEach(fn() => resetTenant());

function storedSession(string $id, User $user): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->getKey(),
        'payload' => '',
        'last_activity' => time(),
    ]);
}

it('keeps a session that owes its code out of the API and two-factor auth-rule:api-2fa', function (
    string $method,
    string $path,
): void {
    ['user' => $user] = tenantUser('owes-code');
    $user->forceFill([
        'two_factor_secret' => 'secret',
        'two_factor_recovery_codes' => '[]',
        'two_factor_confirmed_at' => now(),
    ])->save();

    // The password alone is not enough either.
    $status = actingAs($user, 'web')->withHeader('Origin', 'http://localhost')->json($method, $path, [
        'current_password' => 'password',
        'password' => 'password',
    ])->status();

    expect($status)
        ->toBeIn([401, 403, 422])
        ->and($user->fresh()?->getAttribute('two_factor_secret'))
        ->toBe('secret')
        ->and($user->fresh()?->hasEnabledTwoFactorAuthentication())
        ->toBeTrue();
})->with([
    ['GET',    '/api/v1/properties'],
    ['GET',    '/api/v2/properties'],
    ['GET',    '/api/v1/organisations'],
    ['PATCH',  '/api/v1/auth/user'],
    ['POST',   '/api/v1/auth/two-factor/enable'],
    ['POST',   '/api/v1/auth/two-factor/confirm'],
    ['POST',   '/api/v1/auth/two-factor/recovery-codes'],
    ['DELETE', '/api/v1/auth/two-factor'],
]);

it('asks somebody who comes back on their remember me cookie for the code they owe', function (): void {
    ['user' => $user] = tenantUser('remembered');
    $user->forceFill([
        'two_factor_secret' => Crypt::encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => Crypt::encrypt('["one-code"]'),
        'two_factor_confirmed_at' => now(),
        'remember_token' => 'kept',
    ])->save();

    actingAs($user, 'web')
        ->get('/app')
        ->assertOk()
        ->assertSee('"authenticated":false', false)
        ->assertSee('"twoFactorPending":true', false)
        ->assertSee('"currentOrganisationId":null', false);
    $this->assertGuest('web');
    expect($user->fresh()?->getRememberToken())->toBe('kept');

    $this->postJson('/api/v1/auth/two-factor/challenge', ['code' => 'one-code'])->assertOk();
    $this->get('/app')->assertSee('"authenticated":true', false);
    $this->withHeader('Origin', 'http://localhost')->getJson('/api/v1/properties')->assertOk();
});

it('leaves a session that owes nothing signed in', function (): void {
    ['user' => $user] = tenantUser('owes-nothing');

    actingAs($user, 'web')->get('/app')->assertSee('"authenticated":true', false);
});

it('puts the second factor check on every signed-in API route auth-rule:api-2fa', function (): void {
    $router = app('router');
    $open = [];

    foreach (Route::getRoutes() as $route) {
        $middleware = $router->gatherRouteMiddleware($route);

        if (
            str_starts_with($route->uri(), 'api/')
            && array_filter(
                $middleware,
                static fn(mixed $name): bool => is_string($name) && str_ends_with($name, 'Authenticate:sanctum'),
            ) !== []
            && !in_array(EnforceTwoFactorOnApiSession::class, $middleware, true)
        ) {
            $open[] = $route->uri();
        }
    }

    expect($open)->toBe([]);
});

it('changes the email only with the current password auth-rule:email-change', function (): void {
    ['user' => $user] = tenantUser('email-change');
    $user->forceFill(['email_verified_at' => now()])->save();
    $before = $user->email;
    actingAs($user)->withSession(['two_factor_verified' => true]);

    $this->patchJson('/api/v1/auth/user', ['email' => 'new@example.test'])->assertJsonValidationErrors(
        'current_password',
    );
    $this->patchJson('/api/v1/auth/user', [
        'email' => 'new@example.test',
        'current_password' => 'not-the-password',
    ])->assertJsonValidationErrors('current_password');
    expect($user->fresh()?->email)->toBe($before);

    $this->patchJson('/api/v1/auth/user', [
        'email' => 'new@example.test',
        'current_password' => 'password',
    ])->assertOk();
    expect($user->fresh()?->email)
        ->toBe('new@example.test')
        ->and($user->fresh()?->getAttribute('email_verified_at'))
        ->toBeNull();
});

it('ends every other way in when the password changes, and keeps this session auth-rule:reset-revokes-tokens', function (): void {
    config(['session.driver' => 'database']);
    ['user' => $user] = tenantUser('password-change');
    ['user' => $bystander] = tenantUser('bystander');
    $user->forceFill(['remember_token' => 'old-remember'])->save();
    $user->createToken('integration');
    app(TrustedDeviceGuard::class)->trust($user, 'trusted-browser');
    storedSession('other-browser', $user);
    storedSession('bystander', $bystander);

    actingAs($user)
        ->withSession(['two_factor_verified' => true])
        ->patchJson('/api/v1/auth/user', [
            'current_password' => 'password',
            'password' => 'another-long-password-77',
            'password_confirmation' => 'another-long-password-77',
        ])
        ->assertOk();

    expect($user->tokens()->count())
        ->toBe(0)
        ->and(app(TrustedDeviceGuard::class)->isValidToken($user, 'trusted-browser'))
        ->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'other-browser')->exists())
        ->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'bystander')->exists())
        ->toBeTrue()
        ->and(DB::table('sessions')->where('id', session()->getId())->exists())
        ->toBeTrue()
        ->and($user->fresh()?->getRememberToken())
        ->not->toBe('old-remember');
});

it('ends every session when the password is set from outside one auth-rule:reset-revokes-tokens', function (): void {
    config(['session.driver' => 'database']);
    ['user' => $user] = tenantUser('password-reset');
    $user->createToken('integration');
    storedSession('any-browser', $user);

    $user->forceFill(['password' => 'another-long-password-77'])->save();

    expect($user->tokens()->count())
        ->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->getKey())->exists())
        ->toBeFalse();
});
