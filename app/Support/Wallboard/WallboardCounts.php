<?php

declare(strict_types=1);

namespace App\Support\Wallboard;

use App\Models\CaptureIssue;
use App\Models\CaptureSignOff;
use App\Models\EvidenceRecord;
use App\Models\Inspection;
use App\Models\Lease;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Counts each registered measure for one organisation. Every query names its organisation, so the answer is the
 * same from a request, a queued job or the console, whichever organisation the request itself resolved to.
 */
final class WallboardCounts
{
    /**
     * @return int|null null for a key that is not a registered measure
     */
    public function of(string $measure, int $organisationId): ?int
    {
        return match ($measure) {
            WallboardMeasures::PROPERTIES => self::within(Property::class, $organisationId)->count(),
            WallboardMeasures::ACTIVE_LEASES => self::within(Lease::class, $organisationId)
                ->where('status', '!=', Lease::STATUS_ENDED)
                ->whereNull('moved_out_at')
                ->count(),
            WallboardMeasures::INSPECTIONS_IN_PROGRESS => self::within(Inspection::class, $organisationId)
                ->where('status', Inspection::STATUS_DRAFT)
                ->count(),
            WallboardMeasures::INSPECTIONS_SUBMITTED => self::within(Inspection::class, $organisationId)
                ->where('status', Inspection::STATUS_SUBMITTED)
                ->count(),
            WallboardMeasures::EVIDENCE_ON_FILE => self::within(EvidenceRecord::class, $organisationId)->count(),
            WallboardMeasures::TENANT_SIGN_OFFS => self::within(CaptureSignOff::class, $organisationId)->count(),
            WallboardMeasures::REPORTED_PROBLEMS => self::within(CaptureIssue::class, $organisationId)->count(),
            default => null,
        };
    }

    /**
     * The current value of each named measure, in the shape the dashboard screens load once before following pushes.
     *
     * @param list<string> $measures
     * @return array<string, array{at: string, value: int}>
     */
    public function values(array $measures, int $organisationId): array
    {
        $at = now()->toIso8601String();
        $values = [];

        foreach ($measures as $measure) {
            $value = $this->of($measure, $organisationId);

            if ($value !== null) {
                $values[$measure] = ['at' => $at, 'value' => $value];
            }
        }

        return $values;
    }

    /**
     * The model's rows in the named organisation, in place of the request's own (the OrganisationScoped scope).
     *
     * @param class-string<Model> $model
     */
    private static function within(string $model, int $organisationId): Builder
    {
        /** @var Builder<Model> $query */
        $query = $model::query()->withoutGlobalScope('organisation');

        return $query->where('organisation_id', $organisationId);
    }
}
