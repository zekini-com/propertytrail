<?php

declare(strict_types=1);

namespace App\Support;

/** Which corner of the room, and what kind of shot, a tenant's photo says it is. */
final class CaptureShot
{
    /** @param array<string, mixed> $data validated capture fields */
    public static function corner(array $data): ?int
    {
        return ($data['corner'] ?? null) !== null ? (int) $data['corner'] : null;
    }

    /** @param array<string, mixed> $data validated capture fields */
    public static function kind(array $data): ?string
    {
        return ($data['shot'] ?? null) !== null ? (string) $data['shot'] : null;
    }

    /** @param array<string, mixed> $data validated capture fields */
    public static function detail(array $data): ?string
    {
        return ($data['detail'] ?? null) !== null ? (string) $data['detail'] : null;
    }
}
