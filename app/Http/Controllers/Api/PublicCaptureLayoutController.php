<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AnswersCaptureRequests;
use App\Http\Controllers\Controller;
use App\Http\Requests\LayoutRoomRequest;
use App\Models\CaptureLink;
use App\Models\Lease;
use App\Services\CaptureLinkService;
use App\Services\LeaseLayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The tenant's view and correction of the house sketch, through their capture link. */
final class PublicCaptureLayoutController extends Controller
{
    use AnswersCaptureRequests;

    public function __construct(
        private readonly CaptureLinkService $links,
        private readonly LeaseLayoutService $layout,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $link = $this->unlockedLink($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        return $this->private(['data' => $this->layout->sketch(Lease::query()->findOrFail($link->lease_id))]);
    }

    public function update(LayoutRoomRequest $request, int $room): JsonResponse
    {
        $link = $this->unlockedLink($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        $lease = Lease::query()->findOrFail($link->lease_id);
        /** @var array<string, mixed> $changes */
        $changes = $request->validated();

        if ($this->layout->correct($lease, $room, $changes) === null) {
            return $this->refuse('This link does not cover that room.');
        }

        return $this->private(['data' => $this->layout->sketch($lease)]);
    }
}
