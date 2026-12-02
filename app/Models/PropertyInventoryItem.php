<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One item in a property's reusable baseline, optionally tied to a room.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $property_id
 * @property int|null $area_room_id
 * @property string $label
 * @property int $expected_quantity
 * @property int $sort_order
 */
final class PropertyInventoryItem extends Model
{
    use Auditable;
    use BelongsToOrganisation;

    /** @use HasFactory<\Database\Factories\PropertyInventoryItemFactory> */
    use HasFactory;
    use OrganisationScoped;

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'property_id',
        'area_room_id',
        'label',
        'expected_quantity',
        'sort_order',
    ];
}
