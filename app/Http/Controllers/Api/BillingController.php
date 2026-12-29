<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\EntitlementService;
use App\Support\Tenancy\CurrentOrganisation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class BillingController extends Controller
{
    public function show(EntitlementService $billing, CurrentOrganisation $currentOrganisation): JsonResponse
    {
        // Somebody who belongs to no organisation, such as a removed member, has no plan to read.
        if ($currentOrganisation->id() === null) {
            return response()->json([
                'message' => 'No organisation resolved for this request.',
                'code' => 'TENANT_REQUIRED',
            ], HttpResponse::HTTP_FORBIDDEN);
        }

        return response()->json(['data' => $billing->summary($billing->organisation())]);
    }

    public function webhook(Request $request, EntitlementService $billing): JsonResponse
    {
        $signature = $request->header('X-Fleet-Signature');
        $signature = is_string($signature) ? $signature : null;

        if (!$billing->verifyWebhookSignature($request->getContent(), $signature)) {
            return response()->json(['message' => 'Invalid webhook signature.'], HttpResponse::HTTP_FORBIDDEN);
        }

        if (!$billing->receiveWebhook($request->json()->all())) {
            return response()->json([
                'message' => 'The webhook has no event_id.',
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json(['data' => ['received' => true]]);
    }
}
