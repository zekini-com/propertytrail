<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\QaUserSeeder;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\seed;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn() => resetTenant());

it('seeds one verified QA login that runs its own workspace, however often it runs', function (): void {
    seed(QaUserSeeder::class);
    seed(QaUserSeeder::class);

    $user = User::query()->where('email', QaUserSeeder::EMAIL)->sole();

    expect(Hash::check(QaUserSeeder::PASSWORD, $user->password))
        ->toBeTrue()
        ->and($user->email_verified_at)
        ->not
        ->toBeNull()
        ->and($user->organisations)
        ->toHaveCount(1)
        ->and($user->isAdminIn($user->organisations->first()))
        ->toBeTrue();
});

it('refuses to run outside local and testing', function (): void {
    app()->detectEnvironment(fn(): string => 'production');

    expect(fn() => new QaUserSeeder()->run())->toThrow(RuntimeException::class);
    expect(User::query()->where('email', QaUserSeeder::EMAIL)->exists())->toBeFalse();
});
