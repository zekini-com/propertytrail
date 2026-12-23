<?php

declare(strict_types=1);

use App\Factories\UserWriteFactory;
use App\Models\Organisation;
use App\Models\TermsAcceptance;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn() => resetTenant());

it('registers a user with a new organisation and terms acceptance', function (): void {
    $response = postJson('/api/v1/auth/register', [
        'name' => 'New User',
        'email' => 'new-user@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'organisation_name' => 'New Organisation',
        'terms_version' => config('app.terms_version'),
        'accept_terms' => true,
    ]);

    $response->assertCreated()->assertJsonPath('data.name', 'New User');

    $user = User::query()->where('email', 'new-user@example.test')->firstOrFail();
    expect(Hash::check('password', $user->password))
        ->toBeTrue()
        ->and($user->organisations)
        ->toHaveCount(1)
        ->and($user->organisations()->first()->name)
        ->toBe('New Organisation')
        ->and(TermsAcceptance::query()->where('user_id', $user->id)->sole()->getAttribute('source'))
        ->toBe('register')
        ->and($user->terms_version)
        ->toBe(config('app.terms_version'))
        ->and($user->terms_accepted_at)
        ->not->toBeNull();
    expect(Organisation::query()->where('name', 'New Organisation')->exists())->toBeTrue();
});

it('opens no account without assent to the terms', function (mixed $assent): void {
    postJson('/api/v1/auth/register', [
        'name' => 'No Assent',
        'email' => 'no-assent@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms_version' => config('app.terms_version'),
        'accept_terms' => $assent,
    ])->assertUnprocessable();

    expect(User::query()->where('email', 'no-assent@example.test')->exists())
        ->toBeFalse()
        ->and(TermsAcceptance::query()->count())
        ->toBe(0);
})->with([[false], [null], ['no']]);

it('still refuses an account without assent when the package switch is off', function (): void {
    config(['auth-package.terms.require_on_register' => false]);

    postJson('/api/v1/auth/register', [
        'name' => 'No Assent',
        'email' => 'no-assent@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'accept_terms' => false,
    ])->assertJsonValidationErrors(['terms_accepted']);

    expect(User::query()->where('email', 'no-assent@example.test')->exists())->toBeFalse();
});

it('never updates or deletes a terms acceptance', function (): void {
    ['user' => $user] = tenantUser('append-only');
    $row = TermsAcceptance::query()->where('user_id', $user->id)->sole();

    expect(fn() => $row->forceFill(['terms_version' => 'other'])->save())
        ->toThrow(LogicException::class)
        ->and($row->delete(...))
        ->toThrow(LogicException::class)
        ->and(TermsAcceptance::query()->where('user_id', $user->id)->sole()->getAttribute('terms_version'))
        ->toBe(config('app.terms_version'));
});

it('logs in a user who accepted the current terms', function (): void {
    ['user' => $user] = tenantUser('login');

    postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('data.email', $user->email);
});

it('does not block login for a user who has not accepted the current terms', function (): void {
    $user = app(UserWriteFactory::class)->create([
        'name' => 'No Terms User',
        'email' => 'no-terms@example.test',
        'password' => 'password',
    ]);

    postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('data.email', $user->email);

    expect(TermsAcceptance::query()->where('user_id', $user->id)->exists())->toBeFalse();
});

it('reports terms status through the package endpoint', function (): void {
    ['user' => $user] = tenantUser('terms');

    postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    getJson('/api/v1/auth/terms')
        ->assertOk()
        ->assertJsonPath('data.version', config('app.terms_version'))
        ->assertJsonPath('data.accepted', true);
});

it('requires a two factor code when two factor authentication is enabled', function (): void {
    ['user' => $user] = tenantUser('twofactor');
    $user->forceFill([
        'two_factor_secret' => 'secret',
        'two_factor_recovery_codes' => '[]',
        'two_factor_confirmed_at' => now(),
    ])->save();

    postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ])
        ->assertStatus(202)
        ->assertJsonPath('code', 'TWO_FACTOR_REQUIRED');
});

it('signs out through the web session route', function (): void {
    ['user' => $user] = tenantUser('web-logout');

    actingAs($user)->post('/auth/logout')->assertRedirect('/app');

    $this->assertGuest();
});

it('refuses domain writes when no organisation is resolved', function (): void {
    ['organisation' => $organisation, 'user' => $user] = tenantUser('no-tenant');
    $second = app(\App\Factories\OrganisationWriteFactory::class)->create(['name' => 'Second']);
    app(UserWriteFactory::class)->attachToOrganisation($user, $second, 'viewer');

    actingAs($user)
        ->postJson('/api/v1/properties', propertyPayload())
        ->assertForbidden()
        ->assertJsonPath('code', 'TENANT_REQUIRED');

    expect($organisation->exists)->toBeTrue();
});

it('ends every API token when the password changes, and only then', function (): void {
    ['user' => $user] = tenantUser('tokens');
    $user->createToken('integration');

    actingAs($user)
        ->withSession(['two_factor_verified' => true])
        ->patchJson('/api/v1/auth/user', ['name' => 'Renamed'])
        ->assertOk();
    expect($user->tokens()->count())->toBe(1);

    actingAs($user)
        ->withSession(['two_factor_verified' => true])
        ->patchJson('/api/v1/auth/user', [
            'current_password' => 'password',
            'password' => 'another-long-password-77',
            'password_confirmation' => 'another-long-password-77',
        ])
        ->assertOk();
    expect($user->tokens()->count())->toBe(0);
});
