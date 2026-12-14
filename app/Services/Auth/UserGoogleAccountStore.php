<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Factories\OrganisationWriteFactory;
use App\Factories\UserWriteFactory;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use Zekini\GoogleSignIn\Contracts\GoogleAccountStore;
use Zekini\GoogleSignIn\GoogleIdentity;

/**
 * PropertyTrail's side of Google sign-in (zekini/google-signin): which user a Google identity is, and how
 * a first sign-in opens an account. The package decides the order and refuses an email Google has not verified.
 */
final readonly class UserGoogleAccountStore implements GoogleAccountStore
{
    public function __construct(
        private UserRepository $users,
        private UserWriteFactory $userWrites,
        private OrganisationWriteFactory $organisations,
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

    /** A first Google sign-in opens the account with an organisation of its own, as registering does. */
    #[\Override]
    public function createUser(GoogleIdentity $identity): ?Authenticatable
    {
        $name = $identity->name ?? '';

        $organisation = $this->organisations->create([
            'name' => ($name !== '' ? $name : 'My') . ' Organisation',
        ]);

        $user = $this->userWrites->create([
            'name' => $name !== '' ? $name : 'PropertyTrail User',
            'email' => $identity->email,
            'password' => Str::random(32),
        ]);

        $this->userWrites->attachToOrganisation($user, $organisation, 'admin');

        return $user;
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
