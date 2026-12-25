<?php

declare(strict_types=1);

namespace App\Contracts\Adapters;

/**
 * Checks what tenants sent for instructions aimed at the AI, before any of it reaches a model. Both checks
 * answer null for clean, or the reason the input is held. They throw when no answer could be had, and the
 * caller must then send nothing.
 */
interface AiInputCheckInterface
{
    /** Whether the check is set up; without it, no review is attempted. */
    public function configured(): bool;

    /** Give the exact bytes the model would be sent. */
    public function photo(string $reference, string $jpeg): ?string;

    public function text(string $reference, string $text): ?string;
}
