<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Contracts\Adapters\StorageAdapterInterface;
use App\Http\Controllers\Api\Concerns\AnswersCaptureRequests;
use App\Http\Controllers\Controller;
use App\Http\Requests\CapturePhotoRequest;
use App\Models\AiReviewFlag;
use App\Models\CaptureLink;
use App\Models\EvidenceLink;
use App\Models\Lease;
use App\Models\Organisation;
use App\Models\Property;
use App\Repositories\AreaRoomRepository;
use App\Services\CaptureLinkService;
use App\Services\CaptureNotificationService;
use App\Services\CapturePasskeyService;
use App\Services\CaptureReminderGate;
use App\Services\CaptureSelfieService;
use App\Services\SharedConditionPhotoService;
use App\Support\CaptureExtraPrompts;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * The account-less tenant capture surface. The token travels in a header, never
 * in the path or query, and reaches only what one lease and phase cover.
 */
final class PublicCaptureController extends Controller
{
    use AnswersCaptureRequests;

    public function __construct(
        private readonly CaptureLinkService $links,
        private readonly AreaRoomRepository $areas,
        private readonly StorageAdapterInterface $storage,
        private readonly CaptureSelfieService $selfies,
        private readonly CapturePasskeyService $passkeys,
        private readonly CaptureNotificationService $notifications,
        private readonly SharedConditionPhotoService $shared,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $link = $this->link($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        $lease = Lease::query()->findOrFail($link->lease_id);
        $locked = !$this->isUnlocked($request, $link);
        $header = [
            'capture_key' => $link->lease_id . ':' . $link->phase,
            'property_name' => Property::query()->findOrFail($lease->property_id)->name,
            'landlord_name' => Organisation::query()->find($lease->organisation_id)?->name,
            'phase' => $link->phase,
            'expires_at' => $link->expires_at->toIso8601String(),
            'passkey_registered' => $this->passkeys->registered($link),
            'locked' => $locked,
        ];

        // Until the phone unlocks, the link shows only enough to ask for the unlock.
        if ($locked) {
            return $this->private([
                'data' => [
                    ...$header,
                    'tenant_name' => '',
                    'selfie_taken' => true,
                    'areas' => [],
                    'shared_condition' => [],
                ],
            ]);
        }

        $photos = $this->links->photos($link)->orderBy('id')->get()->groupBy('area_room_id');

        $areas = [];

        foreach ($this->areas->coveredByLease($lease) as $area) {
            $areas[] = [
                'id' => $area->getKey(),
                // Lets the phone recognise a room it created itself once the server knows it.
                ...($area->capture_key === null ? [] : ['room_key' => $area->capture_key]),
                'name' => $area->name,
                // Optional prompts beyond the four corners, by room type; never required.
                'extra_prompts' => CaptureExtraPrompts::for($area->room_type),
                'photos' => $photos->get((int) $area->getKey())?->map($this->photoPayload(...))->values()->all() ?? [],
            ];
        }

        return $this->private([
            'data' => [
                // capture_key lets the phone match queued photos to the same capture after a new link is issued.
                ...$header,
                'tenant_name' => $lease->tenant_name,
                'selfie_taken' => $this->selfies->taken($link),
                'notifications' => $this->notifications->state($link),
                'follow_ups' => $this->followUps($link),
                'areas' => $areas,
                // Only what staff approved from an earlier tenancy, through an allow-list.
                'shared_condition' => $this->shared->forTenant($link->lease_id),
            ],
        ]);
    }

    public function store(CapturePhotoRequest $request, CaptureReminderGate $reminders): JsonResponse
    {
        $link = $this->unlockedLink($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        $lease = Lease::query()->findOrFail($link->lease_id);
        $file = $request->file('file');

        if (!$file instanceof UploadedFile) {
            return $this->refuse('Choose a photo to upload.');
        }

        if (!$reminders->mayCapture($link)) {
            return response()->json([
                'message' => 'Turn on notifications first, so we can remind you to finish. Your photos are saved on this phone.',
                'notifications_required' => true,
            ], Response::HTTP_CONFLICT);
        }

        if ($this->links->photos($link)->count() >= CaptureLinkService::MAX_PHOTOS) {
            return $this->refuse('The photo limit for this capture has been reached.');
        }

        /** @var array<string, mixed> $data */
        $data = $request->validated();
        $photo = $this->links->capture($link, $lease, $file, $data);

        if ($photo === null) {
            return $this->refuse('This link does not cover that room or area.');
        }

        return $this->private(['data' => [
            ...$this->photoPayload($photo),
            'area_room_id' => $photo->area_room_id,
        ]], Response::HTTP_CREATED);
    }

    public function photo(Request $request, int $photo): Response
    {
        $link = $this->unlockedLink($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        $held = $this->links->photos($link)->find($photo);
        $contents = $held === null ? null : $this->storage->get($held->evidenceRecord->storage_path);

        if ($held === null || $contents === null) {
            return response()->json(['message' => 'Photo not found.'], Response::HTTP_NOT_FOUND);
        }

        return response($contents, Response::HTTP_OK, [
            'Content-Type' => $held->evidenceRecord->mime_type,
            'Content-Disposition' => 'attachment',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Photos a person has asked this tenant for. The AI's wording and confidence stay with staff.
     *
     * @return list<array{id: int, area_room_id: int|null, kind: string|null, note: string|null, answered: bool}>
     */
    private function followUps(CaptureLink $link): array
    {
        /** @var Collection<int, AiReviewFlag> $asked */
        $asked = AiReviewFlag::query()
            ->where('lease_id', $link->lease_id)
            ->where('phase', $link->phase)
            ->whereIn('status', [AiReviewFlag::STATUS_REQUESTED, AiReviewFlag::STATUS_ANSWERED])
            ->get()
            ->sortBy('id')
            ->values();
        $followUps = [];

        foreach ($asked as $flag) {
            $followUps[] = [
                'id' => $flag->id,
                'area_room_id' => $flag->area_room_id,
                'kind' => $flag->request_kind,
                'note' => $flag->request_note,
                'answered' => $flag->status === AiReviewFlag::STATUS_ANSWERED,
            ];
        }

        return $followUps;
    }

    /** @return array{id: int, taken_at: ?string} */
    private function photoPayload(EvidenceLink $photo): array
    {
        return ['id' => $photo->id, 'taken_at' => $photo->taken_at?->toIso8601String()];
    }
}
