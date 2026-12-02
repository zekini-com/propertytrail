<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CaptureLink;
use App\Models\EvidenceLink;

/**
 * Photos may be saved once reminders are set up, and until then for the tenant's first room. The app asks
 * for reminders after that room, so a photo of a third room is the first one refused.
 */
final class CaptureReminderGate
{
    private const ROOMS_BEFORE_REMINDERS = 2;

    public function __construct(
        private readonly CaptureNotificationService $notifications,
    ) {}

    public function mayCapture(CaptureLink $link): bool
    {
        return $this->notifications->cleared($link) || $this->roomsPhotographed($link) < self::ROOMS_BEFORE_REMINDERS;
    }

    private function roomsPhotographed(CaptureLink $link): int
    {
        return EvidenceLink::query()
            ->whereIn('capture_link_id', CaptureLink::query()->where('lease_id', $link->lease_id)->select('id'))
            ->whereNotNull('area_room_id')
            ->distinct()
            ->count('area_room_id');
    }
}
