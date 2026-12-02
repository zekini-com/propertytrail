<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CaptureIssueEvent;
use App\Models\CaptureSignOff;

/**
 * The append-only timeline of each reported problem, from first report to resolution. It only
 * ever adds entries; the answers and progress shown elsewhere may change, this record does not.
 */
final class CaptureIssueHistory
{
    public function record(
        CaptureSignOff $signOff,
        ?string $issueKey,
        string $event,
        string $actor,
        ?int $userId = null,
        ?string $note = null,
    ): CaptureIssueEvent {
        return CaptureIssueEvent::query()->create([
            'organisation_id' => $signOff->organisation_id,
            'capture_sign_off_id' => $signOff->id,
            'issue_key' => $issueKey,
            'event' => $event,
            'actor' => $actor,
            'actor_user_id' => $userId,
            'note' => $note,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }

    /** Whether the record as a whole has this event, such as staff acknowledging the tenant's comment. */
    public function hasRecordEvent(CaptureSignOff $signOff, string $event): bool
    {
        return CaptureIssueEvent::query()
            ->where('capture_sign_off_id', $signOff->id)
            ->whereNull('issue_key')
            ->where('event', $event)
            ->exists();
    }

    /**
     * Each problem's timeline, oldest first, by issue key.
     *
     * @return array<string, list<array{event: string, actor: string, note: ?string, at: string}>>
     */
    public function byIssue(CaptureSignOff $signOff): array
    {
        $timelines = [];

        $entries = CaptureIssueEvent::query()
            ->where('capture_sign_off_id', $signOff->id)
            ->whereNotNull('issue_key')
            ->orderBy('id')
            ->get();

        foreach ($entries as $entry) {
            /** @var CaptureIssueEvent $entry */
            $timelines[(string) $entry->issue_key][] = [
                'event' => (string) $entry->event,
                'actor' => (string) $entry->actor,
                'note' => $entry->note === null ? null : (string) $entry->note,
                'at' => (string) $entry->occurred_at->toIso8601String(),
            ];
        }

        return $timelines;
    }
}
