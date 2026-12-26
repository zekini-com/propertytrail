<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrganisationRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Zekini\Auth\Contracts\SessionRepository;
use Zekini\Auth\Contracts\TrustedDeviceFactory;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $sso_subject
 */
#[Fillable([
    'uuid',
    'name',
    'email',
    'password',
    'avatar',
    'google_id',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'two_factor_confirmed_at',
])]
#[Hidden(['password', 'remember_token', 'sso_subject', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * A new password ends every other way in, whichever route changed it: API tokens, trusted devices, "remember me"
     * and every session but the one that made the change.
     */
    protected static function booted(): void
    {
        static::updating(static function (User $user): void {
            if ($user->isDirty('password')) {
                $user->setRememberToken(Str::random(60));
            }
        });

        static::updated(static function (User $user): void {
            if ($user->wasChanged('password')) {
                $user->tokens()->delete();
                app(TrustedDeviceFactory::class)->revokeAllFor($user->id);
                $user->endOtherSessions();
            }
        });
    }

    private function endOtherSessions(): void
    {
        $sessions = app(SessionRepository::class);

        if (request()->hasSession() && Auth::guard('web')->id() === $this->id) {
            $sessions->revokeOthers($this->id, request()->session()->getId());

            return;
        }

        $sessions->revokeAll($this->id);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * @return BelongsToMany<Organisation, $this, OrganisationUser>
     */
    public function organisations(): BelongsToMany
    {
        return $this
            ->belongsToMany(Organisation::class, 'organisation_user')
            ->using(OrganisationUser::class)
            ->withPivot(['role', 'permissions'])
            ->withTimestamps();
    }

    /**
     * @return \Illuminate\Support\Collection<int, int>
     */
    public function organisationIds(): \Illuminate\Support\Collection
    {
        return $this
            ->organisations()
            ->pluck('organisations.id')
            ->map(fn(mixed $id): int => (int) $id);
    }

    /** @return BelongsToMany<Property, $this> */
    public function assignedProperties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'property_user')->withPivot(['role'])->withTimestamps();
    }

    public function roleIn(Organisation|int $organisation): ?string
    {
        $organisationId = $organisation instanceof Organisation ? $organisation->getKey() : $organisation;
        $pivot = $this->organisations()->whereKey($organisationId)->first()?->getAttribute('pivot');

        return $pivot?->getAttribute('role');
    }

    public function isAdminIn(Organisation|int $organisation): bool
    {
        return $this->roleIn($organisation) === OrganisationRole::Admin->value;
    }
}
