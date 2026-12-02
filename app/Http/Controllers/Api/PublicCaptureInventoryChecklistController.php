<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AnswersCaptureRequests;
use App\Http\Controllers\Controller;
use App\Models\CaptureLink;
use App\Models\Lease;
use App\Services\CaptureInventoryChecklistService;
use App\Services\CaptureLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** The tenant's inventory for the lease's property: one checklist per room, everything Present and Good until flagged. */
final class PublicCaptureInventoryChecklistController extends Controller
{
    use AnswersCaptureRequests;

    public function __construct(
        private readonly CaptureLinkService $links,
        private readonly CaptureInventoryChecklistService $checklist,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $link = $this->unlockedLink($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        return $this->private([
            'data' => $this->checklist->forLink($link, Lease::query()->findOrFail($link->lease_id)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $link = $this->unlockedLink($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        $data = $request->validate([
            'flags' => ['present', 'array', 'max:200'],
            'flags.*.item_id' => ['required', 'integer'],
            'flags.*.status' => ['required', 'string', Rule::in(CaptureInventoryChecklistService::STATUSES)],
            'flags.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        $flags = [];

        foreach ($data['flags'] as $flag) {
            $flags[(int) $flag['item_id']] = ['status' => $flag['status'], 'note' => $flag['note'] ?? null];
        }

        $refusal = $this->checklist->save($link, Lease::query()->findOrFail($link->lease_id), $flags);

        if ($refusal !== null) {
            return $this->refuse($refusal);
        }

        return $this->private(['data' => ['saved' => true]], Response::HTTP_CREATED);
    }
}
