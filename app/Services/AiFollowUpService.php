<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AiReviewFlag;
use App\Models\CaptureLink;
use App\Models\Lease;
use Illuminate\Support\Facades\DB;

/**
 * A person decides what happens to each AI flag: ask the tenant for closer or after-repair photos on
 * the same capture link, or dismiss it. Nothing reaches the tenant before a person approves it.
 */
final class AiFollowUpService
{
    public function __construct(
        private readonly CaptureLinkService $links,
        private readonly CaptureFollowUpNotifier $notifier,
    ) {}

    /**
     * Approves a pending flag as a request to the tenant. The request waits on the lease's capture link
     * and, when the tenant chose a channel, they are told on it. Null means the flag was not pending.
     *
     * @return array{flag: AiReviewFlag, link_live: bool, notified_by: ?string}|null
     */
    public function request(AiReviewFlag $flag, string $kind, ?string $note, int $userId): ?array
    {
        $moved = $this->decide($flag, $userId, [
            'status' => AiReviewFlag::STATUS_REQUESTED,
            'request_kind' => $kind,
            'request_note' => $note,
            'requested_at' => now(),
        ]);

        if (!$moved) {
            return null;
        }

        $flag->refresh();
        $link = $this->liveLink($flag);
        $notifiedBy = $link === null
            ? null
            : $this->notifier->notify(
                $link,
                'ptr-follow-up-' . $flag->id,
                $kind === AiReviewFlag::KIND_AFTER_REPAIR
                    ? 'Please send a photo once the repair is done.'
                    : 'Please send a closer photo of one spot.',
            );

        return ['flag' => $flag, 'link_live' => $link !== null, 'notified_by' => $notifiedBy];
    }

    /** Null means the flag was not pending. */
    public function dismiss(AiReviewFlag $flag, int $userId): ?AiReviewFlag
    {
        $dismissed = $this->decide($flag, $userId, ['status' => AiReviewFlag::STATUS_DISMISSED]);

        return $dismissed ? $flag->refresh() : null;
    }

    /**
     * Moves a flag out of pending exactly once, even when two people decide at the same moment.
     *
     * @param array<string, mixed> $changes
     */
    private function decide(AiReviewFlag $flag, int $userId, array $changes): bool
    {
        /** @var bool $decided */
        $decided = DB::transaction(static function () use ($flag, $userId, $changes): bool {
            /** @var AiReviewFlag|null $held */
            $held = AiReviewFlag::query()->whereKey($flag->getKey())->lockForUpdate()->first();

            if ($held === null || $held->status !== AiReviewFlag::STATUS_PENDING) {
                return false;
            }

            $held->forceFill([...$changes, 'reviewed_by_user_id' => $userId, 'reviewed_at' => now()])->save();

            return true;
        });

        return $decided;
    }

    private function liveLink(AiReviewFlag $flag): ?CaptureLink
    {
        $lease = Lease::query()->find($flag->lease_id);
        $link = $lease === null ? null : $this->links->current($lease);

        return $link !== null && $link->phase === $flag->phase ? $link : null;
    }
}
