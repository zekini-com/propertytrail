<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AiReviewFlag;
use App\Models\CaptureLink;
use App\Models\EvidenceLink;

/** The tenant's photos that answer a follow-up request a person approved. */
final class AiFollowUpAnswers
{
    /**
     * The request an upload answers: null when it answers none, false when it names a request that does not
     * exist, is not approved or is for another room.
     *
     * @param array<string, mixed> $data validated capture fields
     */
    public function forUpload(CaptureLink $link, int $areaId, array $data): AiReviewFlag|false|null
    {
        if (($data['ai_flag_id'] ?? null) === null) {
            return null;
        }

        /** @var AiReviewFlag|null $flag */
        $flag = AiReviewFlag::query()
            ->where('lease_id', $link->lease_id)
            ->where('phase', $link->phase)
            ->whereIn('status', [AiReviewFlag::STATUS_REQUESTED, AiReviewFlag::STATUS_ANSWERED])
            ->where('area_room_id', $areaId)
            ->find((int) $data['ai_flag_id']);

        return $flag ?? false;
    }

    /** Ties a photo to the request it answers; the first photo closes the request, later ones are still linked. */
    public function attach(EvidenceLink $photo, ?AiReviewFlag $flag): void
    {
        if ($flag === null) {
            return;
        }

        if ($photo->ai_review_flag_id === null) {
            $photo->forceFill(['ai_review_flag_id' => $flag->id])->save();
        }

        if ($flag->status === AiReviewFlag::STATUS_REQUESTED) {
            $flag->forceFill(['status' => AiReviewFlag::STATUS_ANSWERED, 'answered_at' => now()])->save();
        }
    }
}
