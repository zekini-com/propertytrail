<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Factories\UserWriteFactory;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Contracts\Auth\Authenticatable;
use Zekini\GoogleSignIn\Contracts\GoogleAccountStore;
use Zekini\GoogleSignIn\GoogleIdentity;

/**
 * PropertyTrail's side of Google sign-in (zekini/sign-in): which user a Google identity is. The package
 * decides the order and refuses an email Google has not verified.
 */
final readonly class UserGoogleAccountStore implements GoogleAccountStore
{
    public function __construct(
        private UserRepository $users,
        private UserWriteFactory $userWrites,
    ) {}

    #[\Override]
    public function findByProviderId(string $provider, string $providerId): ?Authenticatable
    {
        return $this->users->findByGoogleId($providerId);
    }

    #[\Override]
    public function findByEmail(string $email): ?Authenticatable
    {
        return $this->users->findByEmail($email);
    }

    #[\Override]
    public function link(Authenticatable $user, GoogleIdentity $identity): void
    {
        if ($user instanceof User && $user->getAttribute('google_id') === null) {
            $this->userWrites->linkGoogle($user, $identity->providerId);
        }
    }

    #[\Override]
    public function markEmailVerified(Authenticatable $user): void
    {
        if ($user instanceof User) {
            $this->userWrites->markEmailVerified($user);
        }
    }

    /** Nobody: PropertyTrail is internal, and its people are added one by one. */
    #[\Override]
    public function createUser(GoogleIdentity $identity): ?Authenticatable
    {
        return null;
    }

    /**
     * Only an account whose email was verified here is joined, because someone else may have registered an
     * unverified one, and never an account that already answers to another Google identity.
     */
    #[\Override]
    public function canLinkByEmail(Authenticatable $user): bool
    {
        return (
            $user instanceof User
            && $user->getAttribute('email_verified_at') !== null
            && $user->getAttribute('google_id') === null
        );
    }
}
