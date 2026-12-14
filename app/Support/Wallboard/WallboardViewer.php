<?php

declare(strict_types=1);

namespace App\Support\Wallboard;

use App\Enums\OrganisationRole;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Support\Tenancy\CurrentOrganisation;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Zekini\Wallboard\Contracts\ViewerResolver;

/**
 * Tells the wallboard package who is looking. The client is the organisation the request resolved to, never a
 * request parameter. The figures are organisation-wide totals, so only the roles that work across the whole
 * portfolio hold a right: an admin sees and arranges, a property manager sees. Everyone else is assigned to single
 * properties and holds none.
 */
final readonly class WallboardViewer implements ViewerResolver
{
    public const string VIEW = 'wallboard.view';
    public const string EDIT = 'wallboard.edit';

    public function __construct(
        private AuthFactory $auth,
        private CurrentOrganisation $currentOrganisation,
        private UserRepository $users,
    ) {}

    public function clientId(): ?string
    {
        $organisationId = $this->currentOrganisation->id();

        return $organisationId === null ? null : (string) $organisationId;
    }

    public function isAdmin(): bool
    {
        return in_array(self::EDIT, $this->rights(), true);
    }

    public function ownerId(): string
    {
        return (string) $this->auth->guard()->id();
    }

    /**
     * @return list<string>
     */
    public function rights(): array
    {
        return $this->rightsFor($this->ownerId(), $this->clientId());
    }

    /**
     * @return list<string>
     */
    public function rightsFor(string $ownerId, ?string $clientId): array
    {
        if ($clientId === null || !ctype_digit($ownerId) || !ctype_digit($clientId)) {
            return [];
        }

        $user = $this->users->find((int) $ownerId);

        return $user instanceof User ? self::rightsOfRole($user->roleIn((int) $clientId)) : [];
    }

    /**
     * @return list<string>
     */
    private static function rightsOfRole(?string $role): array
    {
        return match ($role) {
            OrganisationRole::Admin->value => [self::VIEW, self::EDIT],
            OrganisationRole::PropertyManager->value => [self::VIEW],
            default => [],
        };
    }
}
