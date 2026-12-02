<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CaptureLink;
use App\Models\CaptureRecordItem;
use App\Models\Lease;
use App\Support\CaptureTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** The meter readings, key counts and inventory items a tenant records for one lease and phase. */
final class CaptureRecordItemService
{
    private const MAX_ITEMS = 200;

    /** @return Collection<int, CaptureRecordItem> oldest first, so the same capture always lists the same way */
    public function forLink(CaptureLink $link): Collection
    {
        return CaptureRecordItem::query()
            ->where('lease_id', $link->lease_id)
            ->where('phase', $link->phase)
            ->orderBy('kind')
            ->orderBy('item_key')
            ->get();
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return string|null the reason it was refused, or null once saved
     */
    public function record(CaptureLink $link, Lease $lease, array $data): ?string
    {
        return DB::transaction(function () use ($link, $lease, $data): ?string {
            // Serialises two devices saving the same item or filling the limit together.
            Lease::query()->lockForUpdate()->find($link->lease_id);

            $scope = [
                'lease_id' => $link->lease_id,
                'phase' => $link->phase,
                'kind' => (string) $data['kind'],
                'item_key' => (string) $data['item_key'],
            ];
            $held = CaptureRecordItem::query()->where($scope)->exists();
            $count = CaptureRecordItem::query()
                ->where('lease_id', $link->lease_id)
                ->where('phase', $link->phase)
                ->count();

            if (!$held && $count >= self::MAX_ITEMS) {
                return 'The limit of recorded items for this capture has been reached.';
            }

            CaptureRecordItem::query()->updateOrCreate($scope, [
                'organisation_id' => $lease->organisation_id,
                'capture_link_id' => $link->id,
                'label' => (string) $data['label'],
                'reading' => isset($data['reading']) ? trim((string) $data['reading']) : null,
                'expected_quantity' => $data['expected_quantity'] ?? null,
                'actual_quantity' => $data['actual_quantity'] ?? null,
                'condition' => $data['condition'] ?? null,
                'note' => ($data['note'] ?? null) === null ? null : trim((string) $data['note']),
                'recorded_by' => $lease->tenant_name,
                'recorded_at' => CaptureTime::from($data['taken_at'] ?? null),
            ]);

            return null;
        });
    }
}
