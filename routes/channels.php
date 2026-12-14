<?php

declare(strict_types=1);

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Broadcast;

// One private channel per organisation: only its own members may listen (standards docs/websocket-broadcasting.md).
Broadcast::channel('organisation.{organisationId}', static fn(
    User $user,
    int $organisationId,
): bool => app(UserRepository::class)->belongsToOrganisation($user, $organisationId));
