<?php

declare(strict_types=1);

namespace App\Services;

use App\Factories\AreaRoomWriteFactory;
use App\Models\AreaRoom;

/** The floor a tenant says a room is on, and which way and how steeply the phone pointed for a photo. */
final class CaptureLayoutNotes
{
    public function __construct(
        private readonly AreaRoomWriteFactory $rooms,
    ) {}

    /** @param array<string, mixed> $data validated capture fields */
    public function floor(array $data): ?int
    {
        return $this->whole($data, 'floor_level');
    }

    /**
     * @param array<string, mixed> $data validated capture fields
     * @return array{capture_heading: int|null, capture_tilt: int|null}
     */
    public function orientation(array $data): array
    {
        return [
            'capture_heading' => $this->whole($data, 'heading'),
            'capture_tilt' => $this->whole($data, 'tilt'),
        ];
    }

    /**
     * A listed unit room learns its floor from the first answer; site areas are shared, so they never do.
     *
     * @param array<string, mixed> $data validated capture fields
     */
    public function noteFloor(AreaRoom $room, array $data): void
    {
        $floor = $this->floor($data);

        if ($room->property_id !== null && $room->floor_level === null && $floor !== null) {
            $this->rooms->update($room, ['floor_level' => $floor]);
        }
    }

    /** @param array<string, mixed> $data */
    private function whole(array $data, string $key): ?int
    {
        return ($data[$key] ?? null) === null ? null : (int) $data[$key];
    }
}
