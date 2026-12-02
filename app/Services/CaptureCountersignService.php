<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CaptureCountersignature;
use App\Models\CaptureIssueEvent;
use App\Models\CaptureIssueResponse;
use App\Models\CaptureSignOff;
use App\Support\SignatureImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The landlord's side of a joint inspection: staff answer each problem the tenant reported,
 * then countersign the same hashed record. The signature binds the tenant's content hash and
 * every answer; once countersigned the answers are frozen.
 */
final class CaptureCountersignService
{
    /** @var array<string, string> the history entry each staff answer adds */
    private const HISTORY_EVENTS = [
        CaptureIssueResponse::ACKNOWLEDGED => CaptureIssueEvent::STAFF_ACCEPTED,
        CaptureIssueResponse::PRE_EXISTING => CaptureIssueEvent::STAFF_PRE_EXISTING,
        CaptureIssueResponse::DISPUTED => CaptureIssueEvent::STAFF_DISPUTED,
        CaptureIssueResponse::INFO_REQUESTED => CaptureIssueEvent::INFO_REQUESTED,
        CaptureIssueResponse::REPAIR_PLANNED => CaptureIssueEvent::REPAIR_PLANNED,
        CaptureIssueResponse::REPAIR_COMPLETED => CaptureIssueEvent::REPAIR_COMPLETED,
    ];

    public function __construct(
        private readonly CaptureIssueHistory $history,
    ) {}

    /**
     * The problems in a signed record, each with a stable key (room id and position in that room).
     *
     * @return list<array{key: string, room: string, kind: string, note: string}>
     */
    public function issues(CaptureSignOff $signOff): array
    {
        $issues = [];

        foreach ((array) ($signOff->content['rooms'] ?? []) as $room) {
            foreach (array_values((array) ($room['issues'] ?? [])) as $position => $issue) {
                $issues[] = [
                    'key' => $room['id'] . ':' . $position,
                    'room' => (string) $room['name'],
                    'kind' => (string) $issue['kind'],
                    'note' => (string) $issue['note'],
                ];
            }
        }

        return $issues;
    }

    public function countersignature(CaptureSignOff $signOff): ?CaptureCountersignature
    {
        return CaptureCountersignature::query()->where('capture_sign_off_id', $signOff->id)->first();
    }

    /** @return Collection<int, CaptureIssueResponse> */
    public function responses(CaptureSignOff $signOff): Collection
    {
        return CaptureIssueResponse::query()->where('capture_sign_off_id', $signOff->id)->orderBy('issue_key')->get();
    }

    /** @return list<array{key: string, room: string, kind: string, note: string}> the problems with no answer yet */
    public function unanswered(CaptureSignOff $signOff): array
    {
        $answered = $this->responses($signOff)->pluck('issue_key')->all();

        return array_values(array_filter(
            $this->issues($signOff),
            static fn(array $issue): bool => !in_array($issue['key'], $answered, true),
        ));
    }

    /** @throws InvalidArgumentException with the reason to show staff */
    public function respond(
        CaptureSignOff $signOff,
        string $issueKey,
        string $response,
        ?string $note,
        ?int $userId,
    ): CaptureIssueResponse {
        if (!in_array($response, CaptureIssueResponse::RESPONSES, true)) {
            throw new InvalidArgumentException(
                'Choose accepted, pre-existing, disputed, more information, planned repair or repair completed.',
            );
        }

        $note = $note === null ? null : trim($note);
        $note = $note === '' ? null : $note;

        if ($response === CaptureIssueResponse::DISPUTED && $note === null) {
            throw new InvalidArgumentException('Say why you dispute this problem.');
        }

        if ($response === CaptureIssueResponse::INFO_REQUESTED && $note === null) {
            throw new InvalidArgumentException('Say what more information you need.');
        }

        if (!in_array($issueKey, array_column($this->issues($signOff), 'key'), true)) {
            throw new InvalidArgumentException('That problem is not in this record.');
        }

        /** @var CaptureIssueResponse */
        return DB::transaction(function () use ($signOff, $issueKey, $response, $note, $userId): CaptureIssueResponse {
            $this->assertOpen($signOff);

            $held = CaptureIssueResponse::query()->updateOrCreate([
                'capture_sign_off_id' => $signOff->id,
                'issue_key' => $issueKey,
            ], [
                'organisation_id' => $signOff->organisation_id,
                'response' => $response,
                'note' => $note,
                'responded_by_user_id' => $userId,
                'responded_at' => now(),
            ]);

            $this->history->record(
                $signOff,
                $issueKey,
                self::HISTORY_EVENTS[$response],
                CaptureIssueEvent::ACTOR_STAFF,
                $userId,
                $note,
            );

            $this->audit($signOff, 'capture_issue_responded', $userId, [
                'issue_key' => $issueKey,
                'response' => $response,
            ]);

            return $held;
        });
    }

    /**
     * Staff confirm they have read what the tenant wrote or disputed. It does not agree with it:
     * it only unlocks the countersignature, and both positions stay in the history.
     *
     * @throws InvalidArgumentException with the reason to show staff
     */
    public function acknowledgeTenantNote(CaptureSignOff $signOff, ?string $note, ?int $userId): void
    {
        $note = $note === null ? null : trim($note);
        $note = $note === '' ? null : $note;

        DB::transaction(function () use ($signOff, $note, $userId): void {
            $this->assertOpen($signOff);

            if (!$signOff->hasTenantNote()) {
                throw new InvalidArgumentException('The tenant added nothing to acknowledge.');
            }

            if ($this->history->hasRecordEvent($signOff, CaptureIssueEvent::TENANT_NOTE_ACKNOWLEDGED)) {
                return;
            }

            $this->history->record(
                $signOff,
                null,
                CaptureIssueEvent::TENANT_NOTE_ACKNOWLEDGED,
                CaptureIssueEvent::ACTOR_STAFF,
                $userId,
                $note,
            );

            $this->audit($signOff, 'capture_tenant_note_acknowledged', $userId, []);
        });
    }

    /** Whether the tenant's comment or dispute still waits for staff to acknowledge it. */
    public function awaitingTenantNoteAcknowledgement(CaptureSignOff $signOff): bool
    {
        return $signOff->hasTenantNote()
        && !$this->history->hasRecordEvent($signOff, CaptureIssueEvent::TENANT_NOTE_ACKNOWLEDGED);
    }

    /** @throws InvalidArgumentException with the reason to show staff */
    public function countersign(
        CaptureSignOff $signOff,
        string $signerName,
        string $signature,
        ?int $userId,
    ): CaptureCountersignature {
        SignatureImage::assertValid($signature);

        /** @var CaptureCountersignature */
        return DB::transaction(function () use ($signOff, $signerName, $signature, $userId): CaptureCountersignature {
            $this->assertOpen($signOff);

            if ($this->awaitingTenantNoteAcknowledgement($signOff)) {
                throw new InvalidArgumentException(
                    $signOff->position() === CaptureSignOff::POSITION_DISPUTES
                        ? 'The tenant disputes this record. Acknowledge their dispute before you countersign.'
                        : 'The tenant added a comment. Acknowledge it before you countersign.',
                );
            }

            $pending = $this->responses($signOff)->where('response', CaptureIssueResponse::INFO_REQUESTED)->count();

            if ($pending > 0) {
                throw new InvalidArgumentException('You asked for more information on a problem. Answer it first.');
            }

            $missing = count($this->unanswered($signOff));

            if ($missing > 0) {
                throw new InvalidArgumentException(
                    $missing === 1
                        ? 'Answer the 1 reported problem before you countersign.'
                        : "Answer the {$missing} reported problems before you countersign.",
                );
            }

            $countersignature = CaptureCountersignature::query()->create([
                'organisation_id' => $signOff->organisation_id,
                'capture_sign_off_id' => $signOff->id,
                'signer_user_id' => $userId,
                'signer_name' => trim($signerName),
                'signature_image' => $signature,
                'content_hash' => $signOff->content_hash,
                'responses_hash' => $this->responsesHash($signOff),
                'signed_at' => now(),
            ]);

            $this->audit($signOff, 'capture_countersigned', $userId, [
                'content_hash' => $signOff->content_hash,
                'responses_hash' => $countersignature->responses_hash,
            ]);

            return $countersignature;
        });
    }

    /** Fingerprint of every answer, so the countersignature shows exactly what staff said. */
    public function responsesHash(CaptureSignOff $signOff): string
    {
        $answers = $this
            ->responses($signOff)
            ->map(static fn(CaptureIssueResponse $held): array => [
                'issue_key' => $held->issue_key,
                'response' => $held->response,
                'note' => $held->note,
            ])
            ->values()
            ->all();

        return hash('sha256', json_encode(
            $answers,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));
    }

    private function assertOpen(CaptureSignOff $signOff): void
    {
        // Serialises two staff acting at once on the same record.
        CaptureSignOff::query()->lockForUpdate()->find($signOff->id);

        if ($this->countersignature($signOff) !== null) {
            throw new InvalidArgumentException('This record is already countersigned.');
        }

        $superseded = CaptureSignOff::query()
            ->where('lease_id', $signOff->lease_id)
            ->where('phase', $signOff->phase)
            ->where('version', '>', $signOff->version)
            ->exists();

        if ($superseded) {
            throw new InvalidArgumentException('The tenant has signed a later version. Use that one.');
        }
    }

    /** @param array<string, mixed> $values */
    private function audit(CaptureSignOff $signOff, string $event, ?int $userId, array $values): void
    {
        AuditLog::query()->create([
            'organisation_id' => $signOff->organisation_id,
            'actor_user_id' => $userId,
            'auditable_type' => $signOff->getMorphClass(),
            'auditable_id' => $signOff->getKey(),
            'event' => $event,
            'new_values' => ['lease_id' => $signOff->lease_id, 'phase' => $signOff->phase, ...$values],
        ]);
    }
}
