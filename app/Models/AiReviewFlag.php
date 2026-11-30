<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A possible concern the AI raised about one room, with how sure it was. A suggestion for a person to approve:
 * never a finding, and never a decision on liability, deposits, claims or safety.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $lease_id
 * @property string $phase
 * @property int|null $area_room_id
 * @property string $concern
 * @property int $confidence
 * @property list<int> $source_evidence_link_ids
 * @property string $provider
 * @property string $model
 * @property string $status
 * @property string|null $request_kind
 * @property string|null $request_note
 * @property int|null $reviewed_by_user_id
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 * @property \Illuminate\Support\Carbon|null $requested_at
 * @property \Illuminate\Support\Carbon|null $answered_at
 */
final class AiReviewFlag extends Model
{
    use Auditable;
    use BelongsToOrganisation;
    use OrganisationScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_ANSWERED = 'answered';

    public const STATUS_DISMISSED = 'dismissed';

    public const KIND_CLOSER = 'closer';

    public const KIND_AFTER_REPAIR = 'after_repair';

    public const KINDS = [self::KIND_CLOSER, self::KIND_AFTER_REPAIR];

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'lease_id',
        'phase',
        'area_room_id',
        'concern',
        'confidence',
        'source_evidence_link_ids',
        'provider',
        'model',
        'status',
        'request_kind',
        'request_note',
        'reviewed_by_user_id',
        'reviewed_at',
        'requested_at',
        'answered_at',
    ];

    /** The tenant's follow-up photos, each linked back to this flag. @return HasMany<EvidenceLink, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(EvidenceLink::class, 'ai_review_flag_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'source_evidence_link_ids' => 'array',
            'confidence' => 'integer',
            'reviewed_at' => 'datetime',
            'requested_at' => 'datetime',
            'answered_at' => 'datetime',
        ];
    }
}
