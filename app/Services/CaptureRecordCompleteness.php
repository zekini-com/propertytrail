<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CaptureIssueProgress;
use App\Models\CaptureSignOff;

/** How complete one signed record is, for the staff list: rooms, photos, problems, answered, signatures. */
final class CaptureRecordCompleteness
{
    public function __construct(
        private readonly CaptureCountersignService $countersigns,
        private readonly CaptureIssueProgressService $progress,
    ) {}

    /** @return array{rooms: int, photos: int, problems: int, answered: int, resolved: int, reviewed: bool, tenant_signed: bool, landlord_pending: bool} */
    public function of(CaptureSignOff $signOff): array
    {
        $rooms = (array) ($signOff->content['rooms'] ?? []);
        $problems = count($this->countersigns->issues($signOff));
        $answered = $problems - count($this->countersigns->unanswered($signOff));
        $finished = [CaptureIssueProgress::RESOLVED, CaptureIssueProgress::VERIFIED];
        $resolved = count(array_filter(
            $this->progress->lifecycle($signOff),
            static fn(string $status): bool => in_array($status, $finished, true),
        ));

        return [
            'rooms' => count($rooms),
            'photos' => array_sum(array_map(static fn(array $room): int => self::photosIn($room), $rooms)),
            'problems' => $problems,
            'answered' => $answered,
            'resolved' => $resolved,
            'reviewed' => $answered === $problems,
            'tenant_signed' => true,
            'landlord_pending' => $this->countersigns->countersignature($signOff) === null,
        ];
    }

    /** @param array<array-key, mixed> $room */
    private static function photosIn(array $room): int
    {
        $own = count((array) ($room['photos'] ?? []));

        foreach ((array) ($room['issues'] ?? []) as $issue) {
            $own += count((array) ($issue['photos'] ?? []));
        }

        return $own;
    }
}
