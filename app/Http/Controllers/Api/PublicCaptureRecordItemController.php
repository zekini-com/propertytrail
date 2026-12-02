<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AnswersCaptureRequests;
use App\Http\Controllers\Controller;
use App\Http\Requests\CaptureRecordItemRequest;
use App\Models\CaptureLink;
use App\Models\CaptureRecordItem;
use App\Models\Lease;
use App\Services\CaptureLinkService;
use App\Services\CaptureRecordItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A tenant's meter reading, key count or inventory item, sent through their capture link. */
final class PublicCaptureRecordItemController extends Controller
{
    use AnswersCaptureRequests;

    public function __construct(
        private readonly CaptureLinkService $links,
        private readonly CaptureRecordItemService $items,
    ) {}

    public function store(CaptureRecordItemRequest $request): JsonResponse
    {
        $link = $this->unlockedLink($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        /** @var array<string, mixed> $data */
        $data = $request->validated();
        $refusal = $this->items->record($link, Lease::query()->findOrFail($link->lease_id), $data);

        if ($refusal !== null) {
            return $this->refuse($refusal);
        }

        return $this->private(['data' => ['saved' => true]], Response::HTTP_CREATED);
    }

    public function index(Request $request): JsonResponse
    {
        $link = $this->unlockedLink($request, $this->links);

        if (!$link instanceof CaptureLink) {
            return $link;
        }

        return $this->private([
            'data' => $this->items
                ->forLink($link)
                ->map(static fn(CaptureRecordItem $item): array => [
                    'kind' => $item->kind,
                    'item_key' => $item->item_key,
                    'label' => $item->label,
                    'reading' => $item->reading,
                    'expected_quantity' => $item->expected_quantity,
                    'actual_quantity' => $item->actual_quantity,
                    'condition' => $item->condition,
                    'note' => $item->note,
                ])
                ->values()
                ->all(),
        ]);
    }
}
