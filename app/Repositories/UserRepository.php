<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UserRepository
{
    /** @return Collection<int, User> */
    public function all(): Collection
    {
        return User::query()->orderBy('name')->get();
    }

    public function find(int $id): ?User
    {
        return User::query()->find($id);
    }

    public function findByGoogleId(string $googleId): ?User
    {
        return User::query()->where('google_id', $googleId)->first();
    }

    public function findBySsoSubject(string $subject): ?User
    {
        return User::query()->where('sso_subject', $subject)->first();
    }

    /** The email is matched without regard to case, as sign-in does. */
    public function findByEmail(string $email): ?User
    {
        return User::query()->where(DB::raw('lower(email)'), '=', Str::lower($email))->first();
    }

    public function belongsToOrganisation(User $user, int $organisationId): bool
    {
        return $user->organisations()->whereKey($organisationId)->exists();
    }
}
