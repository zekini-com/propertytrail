<?php

declare(strict_types=1);

use App\Models\TermsAcceptance;
use App\Models\User;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn() => resetTenant());

it('creates an account with its own organisation from a verified Google email', function (): void {
    fakeGoogleUser('new-google@example.test');

    get('/auth/google/callback')->assertRedirect('/app');

    $user = User::query()->where('email', 'new-google@example.test')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->email_verified_at)->not->toBeNull();
    expect($user->google_id)->toBe('google-123');
    expect($user->organisations()->wherePivot('role', 'admin')->count())->toBe(1);
    expect(TermsAcceptance::query()->where('user_id', $user->id)->sole()->getAttribute('source'))->toBe('social');
});

it('refuses an email Google has not verified and says why once', function (): void {
    fakeGoogleUser('unverified@example.test', verified: false);

    get('/auth/google/callback')->assertRedirect('/login');

    $this->assertGuest();
    expect(User::query()->where('email', 'unverified@example.test')->exists())->toBeFalse();

    expect(get('/auth/notice')->assertOk()->json('message'))->toContain('could not confirm your Google email');
    expect(get('/auth/notice')->assertOk()->json('message'))->toBeNull();
});

it('links a verified local account to the matching Google email', function (): void {
    ['user' => $user] = tenantUser('google-link');
    $user->forceFill(['email_verified_at' => now()])->save();
    fakeGoogleUser(strtoupper($user->email));

    get('/auth/google/callback')->assertRedirect('/app');

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->google_id)->toBe('google-123');
});

it('does not link a local account whose email was never verified auth-rule:unverified-join', function (): void {
    ['user' => $user] = tenantUser('google-unverified-local');
    $user->forceFill(['email_verified_at' => null])->save();
    fakeGoogleUser($user->email);

    get('/auth/google/callback')->assertRedirect('/login');

    $this->assertGuest();
    expect($user->refresh()->google_id)->toBeNull();
    expect($user->email_verified_at)->toBeNull();
});

it('does not hand an account linked to one Google identity to another', function (): void {
    ['user' => $user] = tenantUser('google-other-identity');
    $user->forceFill(['email_verified_at' => now(), 'google_id' => 'google-first'])->save();
    fakeGoogleUser($user->email, id: 'google-second');

    get('/auth/google/callback')->assertRedirect('/login');

    $this->assertGuest();
    expect($user->refresh()->google_id)->toBe('google-first');
});

it('does not let Google skip two factor authentication', function (): void {
    ['user' => $user] = tenantUser('google-two-factor');
    $user->forceFill([
        'google_id' => 'google-123',
        'two_factor_secret' => 'secret',
        'two_factor_recovery_codes' => '[]',
        'two_factor_confirmed_at' => now(),
    ])->save();
    fakeGoogleUser($user->email);

    get('/auth/google/callback')
        ->assertRedirect('/app?auth_error=google_two_factor')
        ->assertSessionHas('login.id', $user->id)
        ->assertSessionMissing('two_factor_verified');

    $this->assertGuest();
});

it('returns quietly to sign-in when the person cancels at Google', function (): void {
    get('/auth/google/callback?error=access_denied')->assertRedirect('/login')->assertSessionMissing('error');
});

it('does not send the visitor to Google without a client id', function (): void {
    config(['services.google.client_id' => '']);

    get('/auth/google')->assertRedirect('/login')->assertSessionHas('error');
});

it('keeps the address an older app bundle links to', function (): void {
    get('/auth/google/redirect')->assertRedirect('/auth/google');
});

it('lets somebody who joined through Google turn two-factor on without a password they never had', function (): void {
    fakeGoogleUser('no-password@example.test');
    get('/auth/google/callback')->assertRedirect('/app');

    postJson('/api/v1/auth/two-factor/enable')->assertOk();

    $this->travel(11)->minutes();
    postJson('/api/v1/auth/two-factor/enable')->assertForbidden();
});
