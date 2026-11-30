<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Lease;
use App\Models\RegisterLink;
use App\Models\RegisterTenant;

/**
 * Brings in leases that are current or upcoming, on units we hold, once the tenant is known. A lease that has
 * ended is never created here, only brought up to date if we already hold it.
 */
final class RegisterLeaseSync
{
    /** @param list<array<string, mixed>> $leases */
    public function sync(int $organisationId, int $companyId, string $asOf, array $leases): void
    {
        foreach ($leases as $register) {
            $unit = RegisterLink::lookup(
                $organisationId,
                $companyId,
                RegisterLink::TYPE_UNIT,
                (int) $register['unit_id'],
            );

            $propertyId = $unit?->local_id;

            if ($propertyId !== null) {
                $this->lease($organisationId, $companyId, $asOf, $register, $propertyId);
            }
        }

        RegisterLink::query()
            ->where('organisation_id', $organisationId)
            ->where('company_id', $companyId)
            ->where('record_type', RegisterLink::TYPE_LEASE)
            ->whereNotIn('record_id', array_map(intval(...), array_column($leases, 'id')))
            ->whereNull('gone_at')
            ->update(['gone_at' => now()]);
    }

    /** @param array<string, mixed> $register */
    private function lease(int $organisationId, int $companyId, string $asOf, array $register, int $propertyId): void
    {
        $current = ($register['end_date'] ?? null) === null || (string) $register['end_date'] >= $asOf;
        /** @var RegisterTenant|null $tenant */
        $tenant = RegisterTenant::query()
            ->where('organisation_id', $organisationId)
            ->where('company_id', $companyId)
            ->where('record_id', (int) $register['tenant_id'])
            ->whereNull('gone_at')
            ->first();
        $link = RegisterLink::lookup($organisationId, $companyId, RegisterLink::TYPE_LEASE, (int) $register['id']);

        if ($link === null) {
            if ($current && $tenant !== null) {
                $this->create($organisationId, $companyId, $register, $propertyId, $tenant);
            }

            return;
        }

        if ($link->origin === RegisterLink::ORIGIN_IMPORT && $link->local_id !== null) {
            Lease::query()
                ->whereKey($link->local_id)
                ->update(array_filter(
                    [
                        'end_date' => $register['end_date'] ?? null,
                        'status' => $current ? 'active' : Lease::STATUS_ENDED,
                        'tenant_name' => $tenant?->name,
                        'register_tenant_id' => $tenant?->id,
                    ],
                    static fn(mixed $value, string $key): bool => $value !== null || $key === 'end_date',
                    ARRAY_FILTER_USE_BOTH,
                ));
        }

        $link->forceFill(['gone_at' => null])->save();
    }

    /** @param array<string, mixed> $register */
    private function create(
        int $organisationId,
        int $companyId,
        array $register,
        int $propertyId,
        RegisterTenant $tenant,
    ): void {
        $lease = Lease::query()->create([
            'organisation_id' => $organisationId,
            'property_id' => $propertyId,
            'lease_reference' => sprintf('ACC-%d-L%d', $companyId, (int) $register['id']),
            'tenant_name' => $tenant->name,
            'start_date' => (string) $register['start_date'],
            'end_date' => $register['end_date'] ?? null,
            'status' => 'active',
            'register_tenant_id' => $tenant->id,
        ]);

        RegisterLink::query()->create([
            'organisation_id' => $organisationId,
            'company_id' => $companyId,
            'record_type' => RegisterLink::TYPE_LEASE,
            'record_id' => (int) $register['id'],
            'local_id' => $lease->id,
            'origin' => RegisterLink::ORIGIN_IMPORT,
        ]);
    }
}
