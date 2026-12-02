<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AreaRoom;
use App\Models\CaptureLink;
use App\Models\CaptureRecordItem;
use App\Models\Lease;
use App\Models\PropertyInventoryItem;
use App\Support\ConditionVocabulary;

/**
 * The tenant's inventory as one checklist per room, built from the property baseline.
 * Every item defaults to Present and Good; one tap flags it Missing or Damaged.
 */
final class CaptureInventoryChecklistService
{
    public const PRESENT = 'present';
    public const MISSING = 'missing';
    public const DAMAGED = 'damaged';
    public const STATUSES = [self::PRESENT, self::MISSING, self::DAMAGED];

    public function __construct(
        private readonly CaptureRecordItemService $records,
    ) {}

    /** @return list<array{room_id: int|null, room: string, items: list<array{id: int, label: string, expected_quantity: int, status: string, note: string|null}>}> */
    public function forLink(CaptureLink $link, Lease $lease): array
    {
        $recorded = CaptureRecordItem::query()
            ->where('lease_id', $link->lease_id)
            ->where('phase', $link->phase)
            ->where('kind', CaptureRecordItem::INVENTORY)
            ->get()
            ->keyBy('item_key');
        $rooms = AreaRoom::query()->where('property_id', $lease->property_id)->pluck('name', 'id');
        $groups = [];

        foreach ($this->baseline($lease) as $item) {
            $roomId = $item->area_room_id;
            $key = (string) ($roomId ?? 0);
            $groups[$key] ??= [
                'room_id' => $roomId,
                'room' => $roomId === null ? 'General' : (string) ($rooms[$roomId] ?? 'General'),
                'items' => [],
            ];

            $mark = $recorded->get($this->key($item));
            $groups[$key]['items'][] = [
                'id' => $item->id,
                'label' => $item->label,
                'expected_quantity' => $item->expected_quantity,
                'status' => $mark === null ? self::PRESENT : $this->statusOf($mark),
                'note' => $mark?->note,
            ];
        }

        return array_values($groups);
    }

    /**
     * Saves every baseline item: the ones flagged keep their flag, the rest are Present and Good.
     *
     * @param array<int, array{status: string, note?: string|null}> $flags keyed by baseline item id
     *
     * @return string|null the reason it was refused, or null once saved
     */
    public function save(CaptureLink $link, Lease $lease, array $flags): ?string
    {
        foreach ($this->baseline($lease) as $item) {
            $flag = $flags[$item->id] ?? ['status' => self::PRESENT];
            $status = $flag['status'];

            $refusal = $this->records->record($link, $lease, [
                'kind' => CaptureRecordItem::INVENTORY,
                'item_key' => $this->key($item),
                'label' => $item->label,
                'expected_quantity' => $item->expected_quantity,
                'actual_quantity' => $status === self::MISSING ? 0 : $item->expected_quantity,
                'condition' => match ($status) {
                    self::MISSING => null,
                    self::DAMAGED => ConditionVocabulary::DAMAGED,
                    default => ConditionVocabulary::GOOD,
                },
                'note' => $flag['note'] ?? null,
            ]);

            if ($refusal !== null) {
                return $refusal;
            }
        }

        return null;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, PropertyInventoryItem> */
    private function baseline(Lease $lease): \Illuminate\Database\Eloquent\Collection
    {
        return PropertyInventoryItem::query()
            ->where('property_id', $lease->property_id)
            ->orderBy('area_room_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    private function key(PropertyInventoryItem $item): string
    {
        return 'baseline-' . $item->id;
    }

    private function statusOf(CaptureRecordItem $mark): string
    {
        return match (true) {
            $mark->actual_quantity === 0 => self::MISSING,
            $mark->condition === ConditionVocabulary::DAMAGED => self::DAMAGED,
            default => self::PRESENT,
        };
    }
}
