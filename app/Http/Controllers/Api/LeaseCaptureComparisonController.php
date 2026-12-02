<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Repositories\LeaseRepository;
use App\Services\CapturePhaseComparison;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** Staff's room-by-room comparison of the incoming, interim and outgoing signed records. */
final class LeaseCaptureComparisonController extends Controller
{
    public function __construct(
        private readonly LeaseRepository $leases,
        private readonly CapturePhaseComparison $comparison,
    ) {}

    public function show(int $lease): JsonResponse
    {
        $model = $this->leases->find($lease);

        if ($model === null) {
            return response()->json(['message' => 'Lease not found.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json(['data' => $this->comparison->for($model)], Response::HTTP_OK, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
