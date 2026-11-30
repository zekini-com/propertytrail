<?php

declare(strict_types=1);

namespace App\Services;

use App\Factories\AreaRoomWriteFactory;
use App\Models\AreaRoom;
use App\Models\EvidenceLink;
use App\Models\Lease;
use App\Repositories\AreaRoomRepository;

/**
 * An approximate sketch of the house: rooms by floor, which rooms join, and the
 * compass direction each photo was taken facing. Never a measured plan.
 */
final class LeaseLayoutService
{
    public function __construct(
        private readonly AreaRoomRepository $areas,
        private readonly AreaRoomWriteFactory $writes,
    ) {}

    /** @return array{approximate: bool, floors: list<array<string, mixed>>, joins: list<array{from: int, to: int}>} */
    public function sketch(Lease $lease): array
    {
        $rooms = $this->areas
            ->coveredByLease($lease)
            ->filter(static fn(AreaRoom $room): bool => $room->property_id !== null);
        $headings = EvidenceLink::query()
            ->where('attachable_type', $lease->getMorphClass())
            ->where('attachable_id', $lease->getKey())
            ->whereIn('area_room_id', $rooms->pluck('id'))
            ->whereNotNull('capture_heading')
            ->orderBy('id')
            ->get()
            ->groupBy('area_room_id');

        $floors = $rooms
            ->groupBy(static fn(AreaRoom $room): string => $room->floor_level === null
                ? 'unknown'
                : (string) $room->floor_level)
            ->map(static fn($group, string $level): array => [
                'level' => $level === 'unknown' ? null : (int) $level,
                'rooms' => $group
                    ->map(static fn(AreaRoom $room): array => [
                        'id' => $room->id,
                        'name' => $room->name,
                        'adjoins_area_room_id' => $room->adjoins_area_room_id,
                        'facing' => $headings
                            ->get($room->id, collect())
                            ->map(static fn(EvidenceLink $photo): array => [
                                'heading' => $photo->capture_heading,
                                'tilt' => $photo->capture_tilt,
                            ])
                            ->values()
                            ->all(),
                    ])
                    ->values()
                    ->all(),
            ])
            ->sortBy(static fn(array $floor): int => $floor['level'] ?? PHP_INT_MAX)
            ->values()
            ->all();

        return [
            'approximate' => true,
            'floors' => $floors,
            'joins' => $rooms
                ->filter(static fn(AreaRoom $room): bool => $room->adjoins_area_room_id !== null)
                ->map(static fn(AreaRoom $room): array => [
                    'from' => $room->id,
                    'to' => (int) $room->adjoins_area_room_id,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * A correction by the tenant or staff. Null means the room is not one of the lease's unit rooms,
     * or the room it joins is not.
     *
     * @param array<string, mixed> $changes only the keys present are changed
     */
    public function correct(Lease $lease, int $roomId, array $changes): ?AreaRoom
    {
        $rooms = $this->areas
            ->coveredByLease($lease)
            ->filter(static fn(AreaRoom $room): bool => $room->property_id !== null);
        $room = $rooms->firstWhere('id', $roomId);

        if (!$room instanceof AreaRoom) {
            return null;
        }

        $values = [];

        if (array_key_exists('floor_level', $changes)) {
            $values['floor_level'] = $changes['floor_level'] === null ? null : (int) $changes['floor_level'];
        }

        if (array_key_exists('adjoins_area_room_id', $changes)) {
            $neighbourId = $changes['adjoins_area_room_id'] === null ? null : (int) $changes['adjoins_area_room_id'];

            if ($neighbourId !== null && ($neighbourId === $roomId || !$rooms->contains('id', $neighbourId))) {
                return null;
            }

            $values['adjoins_area_room_id'] = $neighbourId;
        }

        return $this->writes->update($room, $values);
    }
}
