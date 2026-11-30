<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LinkRegisterUnitRequest;
use App\Repositories\PropertyRepository;
use App\Services\RegisterLinkService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** Links a property entered by hand to its unit in Fleet Accounting's property register. */
final class PropertyRegisterLinkController extends Controller
{
    public function __construct(
        private readonly PropertyRepository $properties,
        private readonly RegisterLinkService $links,
    ) {}

    public function store(LinkRegisterUnitRequest $request, int $property): JsonResponse
    {
        $model = $this->properties->find($property);

        if ($model === null) {
            return response()->json(['message' => 'Property not found.'], Response::HTTP_NOT_FOUND);
        }

        $refusal = $this->links->linkByHand(
            $model,
            (int) $request->validated('company_id'),
            (int) $request->validated('unit_id'),
        );

        if ($refusal !== null) {
            return response()->json(['message' => $refusal], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json(['data' => ['linked' => true]], Response::HTTP_CREATED);
    }
}
