<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Property;
use App\Models\RegisterLink;
use App\Support\RegisterClients;
use Illuminate\Support\Facades\DB;

/** Links a unit entered by hand to the register's record of it, so the import neither duplicates nor renames it. */
final class RegisterLinkService
{
    public const REFUSAL_COMPANY = 'This organisation does not import from that company.';

    public const REFUSAL_TAKEN = 'That register unit, or this property, is already linked.';

    /** Null means linked; otherwise why not. */
    public function linkByHand(Property $property, int $companyId, int $unitId): ?string
    {
        if (!RegisterClients::allows($property->organisation_id, $companyId)) {
            return self::REFUSAL_COMPANY;
        }

        /** @var string|null $refusal */
        $refusal = DB::transaction(static function () use ($property, $companyId, $unitId): ?string {
            $taken = RegisterLink::query()
                ->where('record_type', RegisterLink::TYPE_UNIT)
                ->where(static function ($query) use ($property, $companyId, $unitId): void {
                    $query->where(['company_id' => $companyId, 'record_id' => $unitId])->orWhere(
                        'local_id',
                        $property->getKey(),
                    );
                })
                ->lockForUpdate()
                ->exists();

            if ($taken) {
                return self::REFUSAL_TAKEN;
            }

            RegisterLink::query()->create([
                'organisation_id' => $property->organisation_id,
                'company_id' => $companyId,
                'record_type' => RegisterLink::TYPE_UNIT,
                'record_id' => $unitId,
                'local_id' => $property->getKey(),
                'origin' => RegisterLink::ORIGIN_MANUAL,
            ]);

            return null;
        });

        return $refusal;
    }
}
