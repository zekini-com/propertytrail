<?php

declare(strict_types=1);

namespace App\Support;

/** The OAuth clients configured for the property register: one per owning company (services.accounting.register_clients). */
final class RegisterClients
{
    /** @return list<array{organisation_id: int, company_id: int, client_id: string, client_secret: string, scope: string|null}> */
    public static function all(): array
    {
        $configured = config('services.accounting.register_clients');
        $clients = [];

        foreach (is_array($configured) ? $configured : [] as $client) {
            if (is_array($client) && self::complete($client)) {
                $clients[] = [
                    'organisation_id' => (int) $client['organisation_id'],
                    'company_id' => (int) $client['company_id'],
                    'client_id' => (string) $client['client_id'],
                    'client_secret' => (string) $client['client_secret'],
                    'scope' => is_string($client['scope'] ?? null) ? $client['scope'] : null,
                ];
            }
        }

        return $clients;
    }

    /** Whether this organisation imports from that company. */
    public static function allows(int $organisationId, int $companyId): bool
    {
        foreach (self::all() as $client) {
            if ($client['organisation_id'] === $organisationId && $client['company_id'] === $companyId) {
                return true;
            }
        }

        return false;
    }

    /** @param array<array-key, mixed> $client */
    private static function complete(array $client): bool
    {
        foreach (['organisation_id', 'company_id', 'client_id', 'client_secret'] as $key) {
            if (!array_key_exists($key, $client) || $client[$key] === null || $client[$key] === '') {
                return false;
            }
        }

        return true;
    }
}
