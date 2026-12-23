<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\Adapters\AiVisionAdapterInterface;
use App\Contracts\Adapters\StorageAdapterInterface;
use App\Models\AiReviewFlag;
use App\Models\AreaRoom;
use App\Models\CaptureSignOff;
use App\Models\EvidenceLink;
use App\Models\Lease;
use App\Models\Organisation;
use App\Repositories\AreaRoomRepository;
use App\Services\Billing\EntitlementService;
use App\Support\PlainJpeg;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Asks the AI for possible concerns in each captured room. It starts once the property is captured and
 * every area is named, can be switched off, and sends a provider only a room's name and its photos.
 * What comes back are suggestions for a person to approve; none is a finding.
 */
final class AiRoomReviewService
{
    public const REASON_OFF = 'The AI review is switched off.';

    public const REASON_NOT_CAPTURED = 'The AI review starts once the tenant has captured and signed off this phase.';

    public const REASON_UNNAMED = 'Name every area before the AI review.';

    public const REASON_UNAVAILABLE = 'The AI review is unavailable right now. Nothing was changed.';

    public const REASON_CAP = 'The AI review has reached its monthly limit.';

    public const REASON_PLAN_CAP = 'Your plan has used its AI reviews for this month.';

    public function __construct(
        private readonly AiVisionAdapterInterface $vision,
        private readonly StorageAdapterInterface $storage,
        private readonly AreaRoomRepository $areas,
        private readonly EntitlementService $billing,
    ) {}

    /** Null means the review may start; otherwise why it may not. */
    public function refusal(Lease $lease, string $phase): ?string
    {
        return match (true) {
            config('ai.review.enabled') !== true || !$this->vision->configured() => self::REASON_OFF,
            !CaptureSignOff::query()->where('lease_id', $lease->getKey())->where('phase', $phase)->exists()
                => self::REASON_NOT_CAPTURED,
            $this->areas->coveredByLease($lease)->contains(static fn(AreaRoom $area): bool => trim($area->name) === '')
                => self::REASON_UNNAMED,
            default => null,
        };
    }

    /**
     * Reviews every room that has photos and stores the concerns as pending flags, replacing flags a person
     * has not yet acted on. Either every room is reviewed or none changes.
     *
     * @return array{flags: list<AiReviewFlag>}|array{refusal: string}
     */
    public function run(Lease $lease, string $phase): array
    {
        $refusal = $this->refusal($lease, $phase);

        if ($refusal !== null) {
            return ['refusal' => $refusal];
        }

        $found = $this->look($lease, $phase);

        if (is_string($found)) {
            return ['refusal' => $found];
        }

        return ['flags' => $this->store($lease, $phase, $found)];
    }

    /**
     * Asks the provider about each room that has photos. A string is the reason it stopped.
     *
     * @return list<array{room: AreaRoom, link_ids: list<int>, concerns: list<array{concern: string, confidence: int}>}>|string
     */
    private function look(Lease $lease, string $phase): array|string
    {
        $found = [];

        /** @var AreaRoom $room */
        foreach ($this->areas->coveredByLease($lease)->take((int) config('ai.review.max_rooms_per_run')) as $room) {
            $sent = $this->readable($this->roomPhotos($lease, $phase, $room));

            if ($sent === []) {
                continue;
            }

            $capReached = $this->capReached($lease);

            if ($capReached !== null) {
                return $capReached;
            }

            try {
                $concerns = $this->vision->review($room->name, array_map(static fn(array $photo): array => [
                    'mime' => $photo['mime'],
                    'bytes' => $photo['bytes'],
                ], $sent));
            } catch (Throwable) {
                return self::REASON_UNAVAILABLE;
            }

            $found[] = ['room' => $room, 'link_ids' => array_column($sent, 'link_id'), 'concerns' => $concerns];
        }

        return $found;
    }

    /**
     * @param list<array{room: AreaRoom, link_ids: list<int>, concerns: list<array{concern: string, confidence: int}>}> $found
     * @return list<AiReviewFlag>
     */
    private function store(Lease $lease, string $phase, array $found): array
    {
        /** @var list<AiReviewFlag> $flags */
        $flags = DB::transaction(function () use ($lease, $phase, $found): array {
            $stale = AiReviewFlag::query()
                ->where('lease_id', $lease->getKey())
                ->where('phase', $phase)
                ->where('status', AiReviewFlag::STATUS_PENDING)
                ->get();

            foreach ($stale as $old) {
                $old->delete();
            }

            $created = [];

            foreach ($found as $look) {
                foreach ($look['concerns'] as $concern) {
                    $created[] = AiReviewFlag::query()->create([
                        'organisation_id' => $lease->organisation_id,
                        'lease_id' => $lease->getKey(),
                        'phase' => $phase,
                        'area_room_id' => $look['room']->getKey(),
                        'concern' => $concern['concern'],
                        'confidence' => $concern['confidence'],
                        'source_evidence_link_ids' => $look['link_ids'],
                        'provider' => 'anthropic',
                        'model' => $this->vision->model(),
                        'status' => AiReviewFlag::STATUS_PENDING,
                    ]);
                }
            }

            return $created;
        });

        return $flags;
    }

    /**
     * The tenant's photos of one room, oldest first, capped. Follow-up answers are left out of a first look.
     *
     * @return list<array{link_id: int, path: string}>
     */
    private function roomPhotos(Lease $lease, string $phase, AreaRoom $room): array
    {
        /** @var Collection<int, EvidenceLink> $photos */
        $photos = EvidenceLink::query()
            ->with('evidenceRecord')
            ->where('attachable_type', $lease->getMorphClass())
            ->where('attachable_id', $lease->getKey())
            ->where('phase', $phase)
            ->where('area_room_id', $room->getKey())
            ->whereNotNull('capture_link_id')
            ->whereNull('ai_review_flag_id')
            ->orderBy('id')
            ->limit((int) config('ai.review.max_photos_per_room'))
            ->get()
            ->sortBy('id')
            ->values();
        $held = [];

        foreach ($photos as $photo) {
            $held[] = ['link_id' => $photo->id, 'path' => $photo->evidenceRecord->storage_path];
        }

        return $held;
    }

    /**
     * Re-encodes each photo as a plain JPEG, which drops camera metadata such as GPS. A photo that cannot
     * be re-encoded is not sent.
     *
     * @param list<array{link_id: int, path: string}> $photos
     * @return list<array{link_id: int, mime: string, bytes: string}>
     */
    private function readable(array $photos): array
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
     * Counts this call against the organisation's plan, then against the whole app. Null while both have room.
     * An organisation over its plan is stopped first, so its attempts never use up the shared allowance.
     */
    private function capReached(Lease $lease): ?string
    {
        $month = 'ai-review-calls:' . now()->utc()->format('Y-m');
        $organisation = Organisation::query()->find($lease->organisation_id);
        $plan = $organisation instanceof Organisation ? $this->billing->plan($organisation) : [];
        $allowance = (int) ($plan['ai_review_monthly_calls'] ?? 0);

        return match (true) {
            $this->countCall($month . ':organisation:' . $lease->organisation_id) > $allowance => self::REASON_PLAN_CAP,
            $this->countCall($month) > (int) config('ai.review.monthly_call_cap') => self::REASON_CAP,
            default => null,
        };
    }

    private function countCall(string $key): int
    {
        Cache::add($key, 0, now()->utc()->endOfMonth()->addDay());

        return (int) Cache::increment($key);
    }
}
