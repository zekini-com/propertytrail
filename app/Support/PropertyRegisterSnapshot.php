<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Decides whether a pull is a complete snapshot (contract 1.0.0). Only then may a record that is absent be
 * marked gone; any other outcome changes nothing.
 */
final class PropertyRegisterSnapshot
{
    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed> the `data` of a complete pull for this company
     */
    public static function complete(array $body, int $expectedCompanyId): array
    {
        $data = $body['data'] ?? null;

        if (($body['error'] ?? null) !== null || !is_array($data) || ($data['complete'] ?? null) !== true) {
            throw new RuntimeException('The property register is not a complete snapshot.');
        }

        /** @var array<string, mixed> $data */
        $company = $data['company'] ?? null;

        if (!is_array($company) || (int) ($company['id'] ?? 0) !== $expectedCompanyId) {
            throw new RuntimeException('The property register is for a different company than these credentials.');
        }

        PropertyRegisterCounts::assertMatch($data);

        return $data;
    }
}
