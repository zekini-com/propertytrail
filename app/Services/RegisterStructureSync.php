<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Property;
use App\Models\RegisterLink;
use App\Models\Site;

/**
 * Brings the register's properties and units in as our sites and units. A record already linked by hand is
 * only linked, never renamed; one the import made follows the register. Nothing is ever deleted on absence.
 */
final class RegisterStructureSync
{
    /**
     * @param list<array<string, mixed>> $properties
     * @param list<array<string, mixed>> $units
     */
    public function sync(
        int $organisationId,
        int $companyId,
        string $companyName,
        array $properties,
        array $units,
    ): void {
        $addresses = [];

        foreach ($properties as $register) {
            $id = (int) $register['id'];
            $addresses[$id] = is_string($register['address'] ?? null) ? $register['address'] : null;
            $this->site($organisationId, $companyId, $register);
        }

        foreach ($units as $register) {
            if (($register['kind'] ?? null) !== 'unit') {
                continue;
            }

            $this->unit($organisationId, $companyId, $companyName, $register, $addresses);
        }

        $this->markGone($organisationId, $companyId, RegisterLink::TYPE_PROPERTY, array_column($properties, 'id'));
        $this->markGone($organisationId, $companyId, RegisterLink::TYPE_UNIT, array_column($units, 'id'));
    }

    /** @param array<string, mixed> $register */
    private function site(int $organisationId, int $companyId, array $register): void
    {
        $link = RegisterLink::lookup($organisationId, $companyId, RegisterLink::TYPE_PROPERTY, (int) $register['id']);

        if ($link === null) {
            $site = Site::query()->create([
                'organisation_id' => $organisationId,
                'name' => (string) $register['name'],
                'site_type' => 'multi_unit',
            ]);
            $this->link($organisationId, $companyId, RegisterLink::TYPE_PROPERTY, (int) $register['id'], $site->id);

            return;
        }

        if ($link->origin === RegisterLink::ORIGIN_IMPORT && $link->local_id !== null) {
            Site::query()
                ->whereKey($link->local_id)
                ->update(['name' => (string) $register['name']]);
        }

        $link->forceFill(['gone_at' => null])->save();
    }

    /**
     * @param array<string, mixed> $register
     * @param array<int, string|null> $addresses
     */
    private function unit(
        int $organisationId,
        int $companyId,
        string $companyName,
        array $register,
        array $addresses,
    ): void {
        $site = RegisterLink::lookup(
            $organisationId,
            $companyId,
            RegisterLink::TYPE_PROPERTY,
            (int) $register['property_id'],
        );
        $link = RegisterLink::lookup($organisationId, $companyId, RegisterLink::TYPE_UNIT, (int) $register['id']);
        $status = ($register['is_active'] ?? true) === true ? 'active' : 'inactive';

        if ($link === null) {
            $property = Property::query()->create([
                'organisation_id' => $organisationId,
                'site_id' => $site?->local_id,
                'owning_entity_name' => $companyName,
                'name' => (string) $register['name'],
                'reference_code' => sprintf('ACC-%d-U%d', $companyId, (int) $register['id']),
                'address_line_1' => $addresses[(int) $register['property_id']] ?? null,
                'status' => $status,
            ]);
            $this->link($organisationId, $companyId, RegisterLink::TYPE_UNIT, (int) $register['id'], $property->id);

            return;
        }

        if ($link->origin === RegisterLink::ORIGIN_IMPORT && $link->local_id !== null) {
            Property::query()
                ->whereKey($link->local_id)
                ->update([
                    'name' => (string) $register['name'],
                    'status' => $status,
                    'site_id' => $site?->local_id,
                ]);
        }

        $link->forceFill(['gone_at' => null])->save();
    }

    private function link(int $organisationId, int $companyId, string $type, int $recordId, int $localId): void
    {
        RegisterLink::query()->create([
            'organisation_id' => $organisationId,
            'company_id' => $companyId,
            'record_type' => $type,
            'record_id' => $recordId,
            'local_id' => $localId,
            'origin' => RegisterLink::ORIGIN_IMPORT,
        ]);
    }

    /** @param array<array-key, mixed> $seen */
    private function markGone(int $organisationId, int $companyId, string $type, array $seen): void
    {
        RegisterLink::query()
            ->where('organisation_id', $organisationId)
            ->where('company_id', $companyId)
            ->where('record_type', $type)
            ->whereNotIn('record_id', array_map(intval(...), $seen))
            ->whereNull('gone_at')
            ->update(['gone_at' => now()]);
    }
}
