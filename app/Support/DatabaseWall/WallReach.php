<?php

declare(strict_types=1);

namespace App\Support\DatabaseWall;

use App\Models\User;
use Illuminate\Database\Connection;
use Zekini\DatabaseWall\Contracts\Reach;

/**
 * Whose rows the signed-in person may open: every organisation they are a member of, because one request may list or
 * switch between them. A property assignment without a membership opens nothing, as in ResolveCurrentOrganisation.
 */
final class WallReach implements Reach
{
    /** @return list<int> */
    public function of(object $user, Connection $connection): array
    {
        if (!$user instanceof User) {
            return [];
        }

        return array_values(
            $connection
                ->table('organisation_user')
                ->where('user_id', $user->getKey())
                ->pluck('organisation_id')
                ->map(static fn(mixed $id): int => (int) $id)
                ->all(),
        );
    }
}
