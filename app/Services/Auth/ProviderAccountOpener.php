<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Factories\OrganisationWriteFactory;
use App\Factories\UserWriteFactory;
use App\Models\User;
use Illuminate\Support\Str;
use Zekini\GoogleSignIn\GoogleIdentity;

/**
 * Opens the account of somebody whose first sign-in is through Google or Fleet SSO, with an organisation of its
 * own, as registering does. Their email domain never places them in anybody else's organisation.
 */
final readonly class ProviderAccountOpener
{
    public function __construct(
        private UserWriteFactory $users,
        private OrganisationWriteFactory $organisations,
    ) {}

    public function open(GoogleIdentity $identity): User
    {
        $name = $identity->name ?? '';

        $organisation = $this->organisations->create([
            'name' => ($name !== '' ? $name : 'My') . ' Organisation',
        ]);

        $user = $this->users->create([
            'name' => $name !== '' ? $name : 'PropertyTrail User',
            'email' => $identity->email,
            'password' => Str::random(32),
        ]);

        $this->users->attachToOrganisation($user, $organisation, 'admin');

        return $user;
    }
}
