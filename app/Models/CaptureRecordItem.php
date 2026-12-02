<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Something a tenant records beyond a room: a meter reading, a count of keys, remotes or tags,
 * or one inventory item. Photos for these are taken through the capture link in a room named after the kind.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $lease_id
 * @property string $phase
 * @property int|null $capture_link_id
 * @property string $kind
 * @property string $item_key
 * @property string $label
 * @property string|null $reading
 * @property int|null $expected_quantity
 * @property int|null $actual_quantity
 * @property string|null $condition
 * @property string|null $note
 * @property string $recorded_by
 * @property \Illuminate\Support\Carbon $recorded_at
 */
final class CaptureRecordItem extends Model
{
    use Auditable;
    use BelongsToOrganisation;
    use OrganisationScoped;

    public const METER = 'meter';
    public const KEYS = 'keys';
    public const INVENTORY = 'inventory';
    public const KINDS = [self::METER, self::KEYS, self::INVENTORY];
    public const METERS = ['water', 'electricity'];
    public const KEY_TYPES = ['key', 'remote', 'tag'];

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'lease_id',
        'phase',
        'capture_link_id',
        'kind',
        'item_key',
        'label',
        'reading',
        'expected_quantity',
        'actual_quantity',
        'condition',
        'note',
        'recorded_by',
        'recorded_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
        ];
    }
}
