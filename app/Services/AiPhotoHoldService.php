<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\Adapters\AiInputCheckInterface;
use App\Contracts\Adapters\StorageAdapterInterface;
use App\Models\AreaRoom;
use App\Models\EvidenceLink;
use App\Models\Lease;
use App\Support\PlainJpeg;
use Illuminate\Database\Eloquent\Collection;

/**
 * Prepares photos for the AI, decides which of them may go, and marks the ones held back so a person
 * looks at them instead.
 */
final class AiPhotoHoldService
{
    /** Why a photo was held when the room's name, not the photo, failed the check. */
    public const REASON_ROOM_NAME = 'room_name';

    public function __construct(
        private readonly AiInputCheckInterface $inputCheck,
        private readonly StorageAdapterInterface $storage,
    ) {}

    public function configured(): bool
    {
        return $this->inputCheck->configured();
    }

    /**
     * Re-encodes each photo as a plain JPEG, which drops camera metadata such as GPS. A photo that cannot
     * be re-encoded is not sent.
     *
     * @param list<array{link_id: int, path: string}> $photos
     * @return list<array{link_id: int, mime: string, bytes: string}>
     */
    public function readable(array $photos): array
    {
        $sent = [];

        foreach ($photos as $photo) {
            $bytes = PlainJpeg::from($this->storage->get($photo['path']));

            if ($bytes !== null) {
                $sent[] = ['link_id' => $photo['link_id'], 'mime' => 'image/jpeg', 'bytes' => $bytes];
            }
        }

        return $sent;
    }

    /**
     * A room name can be typed by the tenant, so it is checked too; when it is held, so is every photo of the room.
     * Throws when the check cannot answer.
     *
     * @param list<array{link_id: int, mime: string, bytes: string}> $photos
     * @return array<int, ?string> why each photo is held, or null when it is clean, by evidence link id
     */
    public function check(AreaRoom $room, array $photos): array
    {
        if ($photos === []) {
            return [];
        }

        if ($this->inputCheck->text('area-room-' . $room->id, $room->name) !== null) {
            return array_fill_keys(array_column($photos, 'link_id'), self::REASON_ROOM_NAME);
        }

        $results = [];

        foreach ($photos as $photo) {
            $results[$photo['link_id']] = $this->inputCheck->photo(
                'evidence-link-' . $photo['link_id'],
                $photo['bytes'],
            );
        }

        return $results;
    }

    /**
     * Marks each held photo and clears the mark from one that is now clean. An unchanged photo is not saved
     * again, so it keeps the time it was first held.
     *
     * @param array<int, ?string> $checked
     */
    public function mark(array $checked): void
    {
        foreach (EvidenceLink::query()->whereKey(array_keys($checked))->get() as $photo) {
            $reason = $checked[$photo->id] ?? null;

            if ($photo->ai_review_held_reason !== $reason) {
                $photo->update([
                    'ai_review_held_at' => $reason === null ? null : now(),
                    'ai_review_held_reason' => $reason,
                ]);
            }
        }
    }

    /**
     * Photos of a lease the AI was not shown, oldest first, so a person has to look at them.
     *
     * @return list<array{evidence_link_id: int, phase: ?string, area_room_id: ?int, reason: ?string, held_at: ?string}>
     */
    public function held(int $leaseId): array
    {
        /** @var Collection<int, EvidenceLink> $photos */
        $photos = EvidenceLink::query()
            ->where('attachable_type', new Lease()->getMorphClass())
            ->where('attachable_id', $leaseId)
            ->whereNotNull('ai_review_held_at')
            ->get()
            ->sortBy('id')
            ->values();
        $held = [];

        foreach ($photos as $photo) {
            $held[] = [
                'evidence_link_id' => $photo->id,
                'phase' => $photo->phase,
                'area_room_id' => $photo->area_room_id,
                'reason' => $photo->ai_review_held_reason,
                'held_at' => $photo->ai_review_held_at?->toIso8601String(),
            ];
        }

        return $held;
    }
}
