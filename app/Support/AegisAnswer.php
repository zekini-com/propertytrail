<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The Aegis answer itself, from either shape: the bare body, or the fleet envelope {meta, request, data, error}
 * (standards docs/api-contract.md). An error is never clean, whatever it carries.
 */
final class AegisAnswer
{
    /** @return array<array-key, mixed> */
    public static function open(mixed $body): array
    {
        if (!is_array($body)) {
            return [];
        }

        $bare = ($body['verdict'] ?? null) !== null;

        if ($bare || !array_key_exists('data', $body) || !array_key_exists('error', $body)) {
            return $body;
        }

        if ($body['error'] === null) {
            return is_array($body['data']) ? $body['data'] : [];
        }

        $extra = is_array($body['error']) ? $body['error']['extra'] ?? null : null;

        return is_array($extra) && ($extra['verdict'] ?? null) !== 'clean' ? $extra : [];
    }
}
