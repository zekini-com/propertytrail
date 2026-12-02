<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CaptureLink;
use App\Models\Lease;

/**
 * What changed between the incoming, interim and outgoing records, room by room, read from the tenant's
 * latest signed record for each phase. It shows what each record says; it does not decide who is liable.
 */
final class CapturePhaseComparison
{
    public function __construct(
        private readonly CaptureSignOffService $signOffs,
    ) {}

    /**
     * @return array{phases: list<string>, rooms: list<array{name: string, phases: array<string, array{condition: ?string, photo_count: int, problems: list<array{kind: string, note: string}>}|null>, changed: bool}>}
     */
    public function for(Lease $lease): array
    {
        $byPhase = [];

        foreach (CaptureLink::PHASES as $phase) {
            $latest = $this->signOffs->latest((int) $lease->getKey(), $phase);

            if ($latest !== null) {
                $byPhase[$phase] = $latest;
            }
        }

        /** @var array<string, array<string, array{condition: ?string, photo_count: int, problems: list<array{kind: string, note: string}>}>> $rooms */
        $rooms = [];

        foreach ($byPhase as $phase => $signOff) {
            foreach ((array) ($signOff->content['rooms'] ?? []) as $room) {
                $rooms[(string) $room['name']][$phase] = [
                    'condition' => $room['condition'] ?? null,
                    'photo_count' => count((array) ($room['photos'] ?? [])),
                    'problems' => array_map(static fn(array $issue): array => [
                        'kind' => (string) $issue['kind'],
                        'note' => (string) $issue['note'],
                    ], array_values((array) ($room['issues'] ?? []))),
                ];
            }
        }

        $phases = array_keys($byPhase);
        $compared = [];

        foreach ($rooms as $name => $seen) {
            $row = [];

            foreach ($phases as $phase) {
                $row[$phase] = $seen[$phase] ?? null;
            }

            $compared[] = ['name' => $name, 'phases' => $row, 'changed' => $this->changed($row)];
        }

        return ['phases' => $phases, 'rooms' => $compared];
    }

    /**
     * A room changed when it is missing from a record, or its condition or problems differ between records.
     *
     * @param array<string, array{condition: ?string, photo_count: int, problems: list<array{kind: string, note: string}>}|null> $row
     */
    private function changed(array $row): bool
    {
        $signatures = array_map(static fn(?array $room): string => (
            $room === null ? 'missing' : json_encode([$room['condition'], $room['problems']], JSON_THROW_ON_ERROR)
        ), $row);

        return count(array_unique($signatures)) > 1;
    }
}
