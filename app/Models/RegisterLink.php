<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Ties one record of Fleet Accounting's property register to a site, unit or lease here.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $company_id
 * @property string $record_type
 * @property int $record_id
 * @property int|null $local_id
 * @property string $origin
 * @property \Illuminate\Support\Carbon|null $gone_at
 */
final class RegisterLink extends Model
{
    use BelongsToOrganisation;
    use OrganisationScoped;

    public const TYPE_PROPERTY = 'property';

    public const TYPE_UNIT = 'unit';

    public const TYPE_LEASE = 'lease';

    public const ORIGIN_IMPORT = 'import';

    public const ORIGIN_MANUAL = 'manual';

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'company_id',
        'record_type',
        'record_id',
        'local_id',
        'origin',
        'gone_at',
    ];

    /** The link for one register record of one company, or null when it has none yet. */
    public static function lookup(int $organisationId, int $companyId, string $type, int $recordId): ?self
    {
        return self::query()
            ->where('organisation_id', $organisationId)
            ->where('company_id', $companyId)
            ->where('record_type', $type)
            ->where('record_id', $recordId)
            ->first();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['gone_at' => 'datetime'];
    }
}
