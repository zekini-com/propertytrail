<?php

declare(strict_types=1);

namespace App\Factories;

use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Zekini\Auth\Enums\TermsAcceptanceSource;
use Zekini\Auth\Support\TermsAcceptanceService;

final class UserWriteFactory
{
    public function __construct(
        private readonly TermsAcceptanceService $terms,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): User
    {
        return User::query()->create([
            'uuid' => Uuid::uuid4()->toString(),
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
    }

    public function attachToOrganisation(User $user, Organisation $organisation, string $role = 'admin'): void
    {
        if (!$user->organisations()->whereKey($organisation->getKey())->exists()) {
            $user->organisations()->attach($organisation, ['role' => $role]);
        }
    }

    /** Joins the user to the organisation, or changes the role of an existing member. */
    public function setRole(User $user, Organisation $organisation, string $role): void
    {
        $user->organisations()->syncWithoutDetaching([(int) $organisation->getKey() => ['role' => $role]]);
    }

    public function linkGoogle(User $user, string $googleId): void
    {
        $user->forceFill(['google_id' => $googleId])->save();
    }

    public function linkSso(User $user, string $subject): void
    {
        $user->forceFill(['sso_subject' => $subject])->save();
    }

    /** Ends every way into the account that existed until now. What the account owns is untouched. */
    public function resetCredentials(User $user): void
    {
        $user->forceFill([
            'password' => Hash::make(Str::random(32)),
            'remember_token' => null,
            'google_id' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->getKey())->delete();
    }

    /** Stamps the email verified once; a later sign-in never moves the date. */
    public function markEmailVerified(User $user): void
    {
        if ($user->getAttribute('email_verified_at') === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
    }

    public function acceptTerms(User $user, TermsAcceptanceSource $source = TermsAcceptanceSource::Register): void
    {
        $this->terms->record($user, request(), $source);
    }

    public function hasAcceptedTerms(User $user): bool
    {
        return $this->terms->hasAccepted($user);
    }
}
