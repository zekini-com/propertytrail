<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Factories\UserWriteFactory;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Zekini\GoogleSignIn\Contracts\SsoAccountStore;
use Zekini\GoogleSignIn\Contracts\TracksSsoLinks;
use Zekini\GoogleSignIn\GoogleIdentity;

/**
 * PropertyTrail's side of Fleet SSO (standards docs/authentication.md section 10): which user an SSO identity is.
 * Roles stay here; SSO only says who somebody is.
 */
final readonly class UserSsoAccountStore implements SsoAccountStore, TracksSsoLinks
{
    public function __construct(
        private UserRepository $users,
        private UserWriteFactory $userWrites,
    ) {}

    #[\Override]
    public function findBySubject(string $subject): ?Authenticatable
    {
        return $this->users->findBySsoSubject($subject);
    }

    /** Verified here or not: the package also finds a removed person's account this way. */
    #[\Override]
    public function findByEmail(string $email): ?Authenticatable
    {
        return $this->users->findByEmail($email);
    }

    /**
     * Fleet SSO has proved the address. If nobody had proved it here, somebody else may have registered the account,
     * so unless the person is already signed in to it, the password, sessions and tokens it came with stop working.
     */
    #[\Override]
    public function link(Authenticatable $user, string $subject): void
    {
        if (!$user instanceof User) {
            return;
        }

        if ($user->getAttribute('email_verified_at') === null && Auth::id() !== $user->getKey()) {
            $this->userWrites->resetCredentials($user);
        }

        $this->userWrites->markEmailVerified($user);
        $this->userWrites->linkSso($user, $subject);
    }

    /** Nobody: PropertyTrail is internal, and its people are added one by one. */
    #[\Override]
    public function createUser(GoogleIdentity $identity): ?Authenticatable
    {
        return null;
    }

    /**
     * Nobody, so nobody is paused for never having used SSO: the package warns by email first, and PropertyTrail
     * does not send email in production yet.
     *
     * @return list<Authenticatable>
     */
    #[\Override]
    public function unlinked(array $domains): iterable
    {
        return [];
    }

    /** Finds a removed person whose address here differs from the one at Fleet SSO. */
    #[\Override]
    public function subjectOf(Authenticatable $user): ?string
    {
        return $user instanceof User ? $user->sso_subject : null;
    }
}
