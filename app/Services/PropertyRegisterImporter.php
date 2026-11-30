<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\Adapters\PropertyRegisterAdapterInterface;
use App\Models\AuditLog;
use App\Models\Organisation;
use App\Support\PropertyRegisterSnapshot;
use App\Support\Tenancy\CurrentOrganisation;
use Illuminate\Support\Facades\DB;

/**
 * Pulls one owning company's property register from Fleet Accounting and links it to our structure. Read only:
 * nothing is ever written back. A pull that is not a complete snapshot changes nothing.
 */
final class PropertyRegisterImporter
{
    public function __construct(
        private readonly PropertyRegisterAdapterInterface $register,
        private readonly CurrentOrganisation $currentOrganisation,
        private readonly RegisterStructureSync $structure,
        private readonly RegisterTenantSync $tenants,
        private readonly RegisterLeaseSync $leases,
    ) {}

    /**
     * Throws when the pull fails or is not complete, leaving everything as it was.
     *
     * @param array{organisation_id: int, company_id: int, client_id: string, client_secret: string, scope: string|null} $client
     * @return array{properties: int, units: int, leases: int, tenants: int|null}
     */
    public function import(array $client): array
    {
        $organisationId = $client['organisation_id'];
        $companyId = $client['company_id'];
        $pulled = $this->register->pull([
            'client_id' => $client['client_id'],
            'client_secret' => $client['client_secret'],
            'scope' => $client['scope'],
        ]);
        $data = PropertyRegisterSnapshot::complete($pulled, $companyId);

        $this->currentOrganisation->set($organisationId);

        try {
            DB::transaction(function () use ($organisationId, $companyId, $data): void {
                $this->apply($organisationId, $companyId, $data);
            });
        } finally {
            $this->currentOrganisation->clear();
        }

        /** @var array{properties: int, units: int, leases: int, tenants: int|null} $counts */
        $counts = $data['counts'];

        AuditLog::query()->create([
            'organisation_id' => $organisationId,
            'actor_user_id' => null,
            'auditable_type' => new Organisation()->getMorphClass(),
            'auditable_id' => $organisationId,
            'event' => 'property_register_imported',
            'new_values' => ['company_id' => $companyId, 'counts' => $counts],
        ]);

        return $counts;
    }

    /** @param array<string, mixed> $data a complete snapshot */
    private function apply(int $organisationId, int $companyId, array $data): void
    {
        /** @var list<array<string, mixed>> $properties */
        $properties = $data['properties'];
        /** @var list<array<string, mixed>> $units */
        $units = $data['units'];
        /** @var list<array<string, mixed>> $leases */
        $leases = $data['leases'];
        /** @var list<array<string, mixed>>|null $tenants */
        $tenants = $data['tenants'];
        /** @var array{name: string} $company */
        $company = $data['company'];

        $this->structure->sync($organisationId, $companyId, $company['name'], $properties, $units);
        $this->tenants->sync($organisationId, $companyId, $tenants);
        $this->leases->sync($organisationId, $companyId, (string) $data['as_of'], $leases);
    }
}
