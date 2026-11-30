<?php

declare(strict_types=1);

namespace App\Contracts\Adapters;

interface AiVisionAdapterInterface
{
    /** Whether a provider is configured; with none, no review is attempted. */
    public function configured(): bool;

    /** The model that answers, recorded on each flag. */
    public function model(): string;

    /**
     * Looks at one room's photos and lists possible concerns, each with a confidence from 0 to 100.
     * Throws when the provider cannot answer; the caller then reports the review as unavailable.
     *
     * @param list<array{mime: string, bytes: string}> $photos
     * @return list<array{concern: string, confidence: int}>
     */
    public function review(string $roomName, array $photos): array;
}
