<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AcknowledgeTenantNoteRequest;
use App\Http\Requests\AdvanceIssueRequest;
use App\Http\Requests\CountersignRequest;
use App\Http\Requests\RespondToIssueRequest;
use App\Models\CaptureIssueResponse;
use App\Models\CaptureSignOff;
use App\Repositories\LeaseRepository;
use App\Services\CaptureCountersignedTenantNotice;
use App\Services\CaptureCountersignService;
use App\Services\CaptureIssueHistory;
use App\Services\CaptureIssueProgressService;
use App\Services\CaptureRecordCompleteness;
use App\Services\CaptureSignOffCopy;
use App\Services\CaptureSignOffService;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/** Staff side of the tenant's sign-offs for one lease: every version, and its PDF copy. */
final class LeaseCaptureSignOffController extends Controller
{
    public function __construct(
        private readonly LeaseRepository $leases,
        private readonly CaptureSignOffService $signOffs,
        private readonly CaptureSignOffCopy $copies,
        private readonly CaptureCountersignService $countersigns,
        private readonly CaptureIssueProgressService $progress,
        private readonly CaptureRecordCompleteness $completeness,
        private readonly CaptureIssueHistory $history,
        private readonly CaptureCountersignedTenantNotice $finalNotice,
    ) {}

    public function index(int $lease): JsonResponse
    {
        $model = $this->leases->find($lease);

        if ($model === null) {
            return $this->notFound('Lease not found.');
        }

        $all = $this->signOffs->forLease($model);
        $newest = $all->groupBy('phase')->map(static fn($versions): int => (int) $versions->max('version'));
        // A tenant's disagreement goes to the top, so staff see it before anything routine.
        $ordered = $all->sortBy(static fn(CaptureSignOff $signOff): int => $signOff->hasTenantNote() ? 0 : 1)->values();

        return response()->json(
            [
                'data' => $ordered
                    ->map(fn(CaptureSignOff $signOff): array => [
                        'id' => $signOff->id,
                        'phase' => $signOff->phase,
                        'version' => $signOff->version,
                        'reference' => $signOff->reference(),
                        'signer_name' => $signOff->signer_name,
                        'signed_at' => $signOff->signed_at->toIso8601String(),
                        'content_hash' => $signOff->content_hash,
                        'declaration_version' => $signOff->declaration_version,
                        'comment' => $signOff->comment,
                        'phone_unlocked' => $signOff->phone_unlocked,
                        'capture_selfie_id' => $signOff->capture_selfie_id,
                        'attention' => $signOff->attentionReasons(),
                        'superseded' => $signOff->version < $newest->get($signOff->phase, 0),
                        ...$this->landlordSide($signOff),
                    ])
                    ->values()
                    ->all(),
            ],
            Response::HTTP_OK,
            ['Cache-Control' => 'no-store, private'],
        );
    }

    public function copy(int $lease, int $signOff): Response
    {
        $model = $this->leases->find($lease);
        $held = $model === null ? null : CaptureSignOff::query()->where('lease_id', $model->getKey())->find($signOff);

        if ($held === null) {
            return $this->notFound('Sign-off not found.');
        }

        return $this->copies->download($held);
    }

    public function respond(RespondToIssueRequest $request, int $lease, int $signOff, string $issue): JsonResponse
    {
        $held = $this->signOffFor($lease, $signOff);

        if ($held === null) {
            return $this->notFound('Sign-off not found.');
        }

        try {
            $this->countersigns->respond(
                $held,
                $issue,
                (string) $request->validated('response'),
                $request->validated('note'),
                $request->user()?->id,
            );
        } catch (InvalidArgumentException $refused) {
            return $this->refused($refused);
        }

        return response()->json(['data' => $this->landlordSide($held)], Response::HTTP_OK, [
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function advance(AdvanceIssueRequest $request, int $lease, int $signOff, string $issue): JsonResponse
    {
        $held = $this->signOffFor($lease, $signOff);

        if ($held === null) {
            return $this->notFound('Sign-off not found.');
        }

        try {
            $this->progress->advance(
                $held,
                $issue,
                (string) $request->validated('status'),
                $request->validated('note'),
                $request->user()?->id,
            );
        } catch (InvalidArgumentException $refused) {
            return $this->refused($refused);
        }

        return response()->json(['data' => $this->landlordSide($held)], Response::HTTP_OK, [
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function countersign(CountersignRequest $request, int $lease, int $signOff): JsonResponse
    {
        $held = $this->signOffFor($lease, $signOff);

        if ($held === null) {
            return $this->notFound('Sign-off not found.');
        }

        try {
            $this->countersigns->countersign(
                $held,
                (string) $request->validated('signer_name'),
                (string) $request->validated('signature'),
                $request->user()?->id,
            );
        } catch (InvalidArgumentException $refused) {
            return $this->refused($refused);
        }

        $this->finalNotice->send($held);

        return response()->json(['data' => $this->landlordSide($held)], Response::HTTP_CREATED, [
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function acknowledge(AcknowledgeTenantNoteRequest $request, int $lease, int $signOff): JsonResponse
    {
        $held = $this->signOffFor($lease, $signOff);

        if ($held === null) {
            return $this->notFound('Sign-off not found.');
        }

        try {
            $this->countersigns->acknowledgeTenantNote($held, $request->validated('note'), $request->user()?->id);
        } catch (InvalidArgumentException $refused) {
            return $this->refused($refused);
        }

        return response()->json(['data' => $this->landlordSide($held)], Response::HTTP_OK, [
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function signOffFor(int $lease, int $signOff): ?CaptureSignOff
    {
        $model = $this->leases->find($lease);

        return $model === null ? null : CaptureSignOff::query()->where('lease_id', $model->getKey())->find($signOff);
    }

    /**
     * What the landlord has said so far: each problem with its answer, and the countersignature if given.
     *
     * @return array{completeness: array<string, mixed>, tenant_position: string, tenant_disputed_issues: list<string>, awaiting_acknowledgement: bool, issues: list<array<string, mixed>>, countersigned_at: ?string, countersigned_by: ?string, countersign_hash: ?string}
     */
    private function landlordSide(CaptureSignOff $signOff): array
    {
        $answers = $this->countersigns->responses($signOff)->keyBy('issue_key');
        $countersignature = $this->countersigns->countersignature($signOff);
        $lifecycle = $this->progress->lifecycle($signOff);
        $timelines = $this->history->byIssue($signOff);

        return [
            'completeness' => $this->completeness->of($signOff),
            // Both positions stay visible: the tenant's, as signed, and staff's answers below.
            'tenant_position' => $signOff->position(),
            'tenant_disputed_issues' => $signOff->disputedIssueKeys(),
            'awaiting_acknowledgement' => $this->countersigns->awaitingTenantNoteAcknowledgement($signOff),
            'issues' => array_map(
                static function (array $issue) use ($answers, $lifecycle, $timelines): array {
                    /** @var CaptureIssueResponse|null $answer */
                    $answer = $answers->get($issue['key']);

                    return [
                        ...$issue,
                        'response' => $answer?->response,
                        'response_note' => $answer?->note,
                        'status' => $lifecycle[$issue['key']] ?? 'reported',
                        'history' => $timelines[$issue['key']] ?? [],
                    ];
                },
                $this->countersigns->issues($signOff),
            ),
            'countersigned_at' => $countersignature?->signed_at->toIso8601String(),
            'countersigned_by' => $countersignature?->signer_name,
            // Stage 2 of the chain: the hash the countersignature sealed over the tenant's hash and staff's answers.
            'countersign_hash' => $countersignature?->responses_hash,
        ];
    }

    private function refused(InvalidArgumentException $refused): JsonResponse
    {
        return response()->json(['message' => $refused->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function notFound(string $message): JsonResponse
    {
        return response()->json(['message' => $message], Response::HTTP_NOT_FOUND);
    }
}
