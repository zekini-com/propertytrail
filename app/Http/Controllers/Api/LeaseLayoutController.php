<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LayoutRoomRequest;
use App\Repositories\LeaseRepository;
use App\Services\LeaseLayoutService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** Staff view and correction of the approximate house sketch for one lease. */
final class LeaseLayoutController extends Controller
{
    public function __construct(
        private readonly LeaseRepository $leases,
        private readonly LeaseLayoutService $layout,
    ) {}

    public function show(int $lease): JsonResponse
    {
        $model = $this->leases->find($lease);

        if ($model === null) {
            return response()->json(['message' => 'Lease not found.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json(['data' => $this->layout->sketch($model)]);
    }

    public function update(LayoutRoomRequest $request, int $lease, int $room): JsonResponse
    {
        $model = $this->leases->find($lease);

        if ($model === null) {
            return response()->json(['message' => 'Lease not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var array<string, mixed> $changes */
        $changes = $request->validated();

        if ($this->layout->correct($model, $room, $changes) === null) {
            return response()->json(['message' => 'Room not found.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json(['data' => $this->layout->sketch($model)]);
    }
}
