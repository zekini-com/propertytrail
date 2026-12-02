<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CaptureIssueEvent;
use App\Models\CaptureIssueProgress;
use App\Models\CaptureIssueResponse;
use App\Models\CaptureSignOff;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Staff's view of how far each reported problem has got, and how complete a signed record is.
 * It tracks the work, not liability, and may change after countersignature without touching the signed record.
 */
final class CaptureIssueProgressService
{
    public function __construct(
        private readonly CaptureCountersignService $countersigns,
        private readonly CaptureIssueHistory $history,
    ) {}

    /**
     * Where each problem stands: reported, the staff answer, then assigned, resolved, verified.
     *
     * @return array<string, string> status by issue key
     */
    public function lifecycle(CaptureSignOff $signOff): array
    {
        $answers = $this->countersigns->responses($signOff)->keyBy('issue_key');
        $steps = CaptureIssueProgress::query()->where('capture_sign_off_id', $signOff->id)->get()->keyBy('issue_key');
        $status = [];

        foreach ($this->countersigns->issues($signOff) as $issue) {
            $step = $steps->get($issue['key']);
            $answer = $answers->get($issue['key']);

            if ($step !== null) {
                $status[$issue['key']] = $step->status;

                continue;
            }

            $status[$issue['key']] = $answer === null ? 'reported' : $answer->response;
        }

        return $status;
    }

    /**
     * Move an acknowledged problem one step along: assigned, then resolved, then verified.
     *
     * @throws InvalidArgumentException with the reason to show staff
     */
    public function advance(
        CaptureSignOff $signOff,
        string $issueKey,
        string $status,
        ?string $note,
        ?int $userId,
    ): CaptureIssueProgress {
        if (!in_array($issueKey, array_column($this->countersigns->issues($signOff), 'key'), true)) {
            throw new InvalidArgumentException('That problem is not in this record.');
        }

        $note = $note === null ? null : trim($note);
        $note = $note === '' ? null : $note;

        /** @var CaptureIssueProgress */
        return DB::transaction(function () use ($signOff, $issueKey, $status, $note, $userId): CaptureIssueProgress {
            // Serialises two staff acting at once on the same record.
            CaptureSignOff::query()->lockForUpdate()->find($signOff->id);

            $answer = $this->countersigns->responses($signOff)->firstWhere('issue_key', $issueKey);

            if ($answer?->response !== CaptureIssueResponse::ACKNOWLEDGED) {
                throw new InvalidArgumentException('Acknowledge the problem before you track the work on it.');
            }

            $current = CaptureIssueProgress::query()
                ->where('capture_sign_off_id', $signOff->id)
                ->where('issue_key', $issueKey)
                ->first();
            $next = $this->nextStep($current);

            if ($next !== $status) {
                throw new InvalidArgumentException(
                    $next === null ? 'This problem is already verified.' : "The next step for this problem is {$next}.",
                );
            }

            $held = CaptureIssueProgress::query()->updateOrCreate([
                'capture_sign_off_id' => $signOff->id,
                'issue_key' => $issueKey,
            ], [
                'organisation_id' => $signOff->organisation_id,
                'status' => $status,
                'note' => $note,
                'updated_by_user_id' => $userId,
                'updated_at_step' => now(),
            ]);

            $this->history->record($signOff, $issueKey, $status, CaptureIssueEvent::ACTOR_STAFF, $userId, $note);

            AuditLog::query()->create([
                'organisation_id' => $signOff->organisation_id,
                'actor_user_id' => $userId,
                'auditable_type' => $signOff->getMorphClass(),
                'auditable_id' => $signOff->getKey(),
                'event' => 'capture_issue_progressed',
                'new_values' => [
                    'lease_id' => $signOff->lease_id,
                    'phase' => $signOff->phase,
                    'issue_key' => $issueKey,
                    'status' => $status,
                ],
            ]);

            return $held;
        });
    }

    private function nextStep(?CaptureIssueProgress $current): ?string
    {
        if ($current === null) {
            return CaptureIssueProgress::STEPS[0];
        }

        return (
            CaptureIssueProgress::STEPS[(int) array_search($current->status, CaptureIssueProgress::STEPS, true) + 1]
            ?? null
        );
    }
}
