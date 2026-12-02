<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PropertyInventoryItem;
use App\Repositories\PropertyRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The reusable baseline of items a property contains, listed per room. */
final class PropertyInventoryItemController extends Controller
{
    public function __construct(
        private readonly PropertyRepository $properties,
    ) {}

    public function index(int $property): JsonResponse
    {
        if ($this->properties->find($property) === null) {
            return response()->json(['message' => 'Property not found.'], Response::HTTP_NOT_FOUND);
        }

        $items = PropertyInventoryItem::query()
            ->where('property_id', $property)
            ->orderBy('area_room_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $items]);
    }

    public function store(Request $request, int $property): JsonResponse
    {
        if ($this->properties->find($property) === null) {
            return response()->json(['message' => 'Property not found.'], Response::HTTP_NOT_FOUND);
        }

        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'area_room_id' => ['nullable', 'integer', 'exists:areas_rooms,id'],
            'expected_quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);

        $item = PropertyInventoryItem::query()->create([
            'property_id' => $property,
            'label' => $data['label'],
            'area_room_id' => $data['area_room_id'] ?? null,
            'expected_quantity' => $data['expected_quantity'] ?? 1,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        return response()->json(['data' => $item], Response::HTTP_CREATED);
    }

    public function destroy(int $property, int $item): JsonResponse
    {
        $model = PropertyInventoryItem::query()->where('property_id', $property)->find($item);

        if ($model === null) {
            return response()->json(['message' => 'Item not found.'], Response::HTTP_NOT_FOUND);
        }

        $model->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
