<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Support\AuditHistory;
use App\Support\Tenancy\CurrentOrganisation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The whole organisation's audit log, for its admins only; it covers properties a member may not see. */
final class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditLogRepository $auditLogs,
        private readonly CurrentOrganisation $currentOrganisation,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $organisationId = $this->currentOrganisation->id();

        if ($organisationId === null || !$user->isAdminIn($organisationId)) {
            return response()->json(['message' => 'Only an admin can read the audit log.'], Response::HTTP_FORBIDDEN);
        }

        $limit = min(max((int) $request->input('limit', 100), 1), 500);

        $entries = $this->auditLogs
            ->recent($limit)
            ->map(AuditHistory::entry(...))
            ->values()
            ->all();

        return response()->json(['data' => $entries], Response::HTTP_OK, ['Cache-Control' => 'no-store, private']);
    }
}
