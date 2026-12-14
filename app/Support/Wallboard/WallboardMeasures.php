<?php

declare(strict_types=1);

namespace App\Support\Wallboard;

use App\Models\CaptureIssue;
use App\Models\CaptureSignOff;
use App\Models\EvidenceRecord;
use App\Models\Inspection;
use App\Models\Lease;
use App\Models\Property;
use Illuminate\Database\Eloquent\Model;
use Zekini\Wallboard\Contracts\MeasureRegistry;
use Zekini\Wallboard\Support\Measure;

/**
 * The figures a PropertyTrail dashboard pane may show: one organisation's totals, each a plain count. A pane names
 * a measure by its key and never carries a query of its own.
 */
final class WallboardMeasures implements MeasureRegistry
{
    public const string PROPERTIES = 'properties';
    public const string ACTIVE_LEASES = 'active_leases';
    public const string INSPECTIONS_IN_PROGRESS = 'inspections_in_progress';
    public const string INSPECTIONS_SUBMITTED = 'inspections_submitted';
    public const string EVIDENCE_ON_FILE = 'evidence_on_file';
    public const string TENANT_SIGN_OFFS = 'tenant_sign_offs';
    public const string REPORTED_PROBLEMS = 'reported_problems';

    /**
     * The measures a change to each model moves.
     *
     * @var array<class-string<Model>, list<string>>
     */
    public const array MOVED_BY = [
        Property::class => [self::PROPERTIES],
        Lease::class => [self::ACTIVE_LEASES],
        Inspection::class => [self::INSPECTIONS_IN_PROGRESS, self::INSPECTIONS_SUBMITTED],
        EvidenceRecord::class => [self::EVIDENCE_ON_FILE],
        CaptureSignOff::class => [self::TENANT_SIGN_OFFS],
        CaptureIssue::class => [self::REPORTED_PROBLEMS],
    ];

    /**
     * @return list<Measure>
     */
    public function all(): array
    {
        return [
            self::count(self::PROPERTIES, 'Properties', 'properties'),
            self::count(self::ACTIVE_LEASES, 'Active leases', 'leases'),
            self::count(self::INSPECTIONS_IN_PROGRESS, 'Inspections in progress', 'inspections'),
            self::count(self::INSPECTIONS_SUBMITTED, 'Inspections submitted', 'inspections'),
            self::count(self::EVIDENCE_ON_FILE, 'Photos and documents on file', 'files'),
            self::count(self::TENANT_SIGN_OFFS, 'Tenant sign-offs', 'sign-offs'),
            self::count(self::REPORTED_PROBLEMS, 'Problems tenants reported', 'problems'),
        ];
    }

    /**
     * @return list<string>
     */
    public function extraPaneTypes(): array
    {
        return [];
    }

    public function find(string $key): ?Measure
    {
        return array_find($this->all(), static fn(Measure $measure): bool => $measure->key === $key);
    }

    private static function count(string $key, string $label, string $unit): Measure
    {
        return new Measure(
            key: $key,
            label: $label,
            unit: $unit,
            defaultType: 'number',
            rights: [
                WallboardViewer::VIEW,
            ],
        );
    }
}
