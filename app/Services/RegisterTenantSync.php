<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RegisterTenant;

/**
 * Keeps the contact details of tenants on a current or upcoming lease, and nothing else. A tenant who drops
 * out of the register's list has their email and phone removed at once; the record is kept, marked gone.
 */
final class RegisterTenantSync
{
    /** @param list<array<string, mixed>>|null $tenants null means the register did not share tenants this time */
    public function sync(int $organisationId, int $companyId, ?array $tenants): void
    {
        if ($tenants === null) {
            return;
        }

        foreach ($tenants as $register) {
            RegisterTenant::query()->updateOrCreate([
                'organisation_id' => $organisationId,
                'company_id' => $companyId,
                'record_id' => (int) $register['id'],
            ], [
                'name' => (string) $register['name'],
                'email' => is_string($register['email'] ?? null) ? $register['email'] : null,
                'phone' => is_string($register['phone'] ?? null) ? $register['phone'] : null,
                'gone_at' => null,
            ]);
        }

        RegisterTenant::query()
            ->where('organisation_id', $organisationId)
            ->where('company_id', $companyId)
            ->whereNotIn('record_id', array_map(intval(...), array_column($tenants, 'id')))
            ->whereNull('gone_at')
            ->update(['email' => null, 'phone' => null, 'gone_at' => now()]);
    }
}
