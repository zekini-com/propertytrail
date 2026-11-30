<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/** Every count in a property register must equal the length of its list; a null tenants list has a null count. */
final class PropertyRegisterCounts
{
    /** @param array<string, mixed> $data */
    public static function assertMatch(array $data): void
    {
        $counts = is_array($data['counts'] ?? null) ? $data['counts'] : [];
        $sizes = [];

        foreach (['properties', 'units', 'leases', 'tenants'] as $list) {
            $items = $data[$list] ?? null;
            $sizes[$list] = is_array($items) ? count($items) : null;
        }

        foreach ($sizes as $list => $size) {
            // Only the tenants list may be null, and then only when the register says it is not shared.
            if (($counts[$list] ?? null) !== $size || $size === null && $list !== 'tenants') {
                throw new RuntimeException('The property register ' . $list . ' do not match their count.');
            }
        }

        if (($data['tenants_included'] ?? null) !== ($sizes['tenants'] !== null)) {
            throw new RuntimeException(
                'The property register says tenants are shared when they are not, or the reverse.',
            );
        }
    }
}
