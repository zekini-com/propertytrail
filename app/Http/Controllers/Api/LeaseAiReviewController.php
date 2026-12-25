<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AiReviewApproveRequest;
use App\Http\Requests\AiReviewRunRequest;
use App\Models\AiReviewFlag;
use App\Repositories\LeaseRepository;
use App\Services\AiFollowUpService;
use App\Services\AiPhotoHoldService;
use App\Services\AiRoomReviewService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff side of the AI room review. The AI suggests; a person approves what is sent to the tenant.
 */
final class LeaseAiReviewController extends Controller
{
    public function __construct(
        private readonly LeaseRepository $leases,
        private readonly AiRoomReviewService $review,
        private readonly AiFollowUpService $followUps,
        private readonly AiPhotoHoldService $holds,
    ) {}

    public function index(int $lease): JsonResponse
    {
        if ($this->leases->find($lease) === null) {
            return $this->notFound('Lease not found.');
        }

        /** @var Collection<int, AiReviewFlag> $flags */
        $flags = AiReviewFlag::query()
            ->where('lease_id', $lease)
            ->with('answers')
            ->get()
            ->sortBy('id')
            ->values();

        $listed = [];

        foreach ($flags as $flag) {
            $listed[] = $this->payload($flag);
        }

        return response()->json(['data' => $listed, 'meta' => ['held_photos' => $this->holds->held($lease)]]);
    }

    public function run(AiReviewRunRequest $request, int $lease): JsonResponse
    {
        $model = $this->leases->find($lease);

        if ($model === null) {
            return $this->notFound('Lease not found.');
        }

        $result = $this->review->run($model, (string) $request->validated('phase'));

        if (isset($result['refusal'])) {
            return response()->json(['message' => $result['refusal']], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $flags = [];

        foreach ($result['flags'] ?? [] as $created) {
            $flags[] = $this->payload($created);
        }

        return response()->json([
            'data' => $flags,
            'meta' => ['held_photos' => $this->holds->held($lease)],
        ], Response::HTTP_CREATED);
    }

    public function approve(AiReviewApproveRequest $request, int $lease, int $flag): JsonResponse
    {
        $held = $this->flag($lease, $flag);

        if ($held === null) {
            return $this->notFound('Flag not found.');
        }

        $note = $request->validated('note');
        $result = $this->followUps->request(
            $held,
            (string) $request->validated('kind'),
            is_string($note) && $note !== '' ? $note : null,
            (int) Auth::id(),
        );

        if ($result === null) {
            return response()->json(['message' => 'This flag has already been decided.'], Response::HTTP_CONFLICT);
        }

        return response()->json(['data' => [
            ...$this->payload($result['flag']),
            'link_live' => $result['link_live'],
            'notified_by' => $result['notified_by'],
        ]]);
    }

    public function dismiss(int $lease, int $flag): JsonResponse
    {
        $held = $this->flag($lease, $flag);

        if ($held === null) {
            return $this->notFound('Flag not found.');
        }

        $dismissed = $this->followUps->dismiss($held, (int) Auth::id());

        if ($dismissed === null) {
            return response()->json(['message' => 'This flag has already been decided.'], Response::HTTP_CONFLICT);
        }

        return response()->json(['data' => $this->payload($dismissed)]);
    }

    private function flag(int $lease, int $flag): ?AiReviewFlag
    {
        return $this->leases->find($lease) === null
            ? null
            : AiReviewFlag::query()->where('lease_id', $lease)->find($flag);
    }

    /**
     * Before photos are the ones the AI looked at; after photos are what the tenant sent in answer.
     *
     * @return array<string, mixed>
     */
    private function payload(AiReviewFlag $flag): array
    {
        return [
            'id' => $flag->id,
            'phase' => $flag->phase,
            'area_room_id' => $flag->area_room_id,
            'concern' => $flag->concern,
            'confidence' => $flag->confidence,
            'status' => $flag->status,
            'request_kind' => $flag->request_kind,
            'request_note' => $flag->request_note,
            'before_evidence_link_ids' => $flag->source_evidence_link_ids,
            'after_evidence_link_ids' => $flag->answers()->orderBy('id')->pluck('id')->all(),
            'model' => $flag->model,
            'suggested_by_ai' => true,
        ];
    }

    private function notFound(string $message): JsonResponse
    {
        return response()->json(['message' => $message], Response::HTTP_NOT_FOUND);
    }
}
