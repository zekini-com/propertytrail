<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * The landlord's answer to one problem the tenant reported: acknowledged, pre-existing or disputed.
 * It records what staff said; it is not a finding or a decision on liability.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $capture_sign_off_id
 * @property string $issue_key
 * @property string $response
 * @property string|null $note
 * @property int|null $responded_by_user_id
 * @property \Illuminate\Support\Carbon $responded_at
 */
final class CaptureIssueResponse extends Model
{
    use BelongsToOrganisation;
    use OrganisationScoped;

    public const ACKNOWLEDGED = 'acknowledged';
    public const PRE_EXISTING = 'pre_existing';
    public const DISPUTED = 'disputed';
    public const INFO_REQUESTED = 'info_requested';
    public const REPAIR_PLANNED = 'repair_planned';
    public const REPAIR_COMPLETED = 'repair_completed';
    public const RESPONSES = [
        self::ACKNOWLEDGED,
        self::PRE_EXISTING,
        self::DISPUTED,
        self::INFO_REQUESTED,
        self::REPAIR_PLANNED,
        self::REPAIR_COMPLETED,
    ];

    /** The answers that need a reason written down. */
    public const NEEDS_NOTE = [self::DISPUTED, self::INFO_REQUESTED];

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'capture_sign_off_id',
        'issue_key',
        'response',
        'note',
        'responded_by_user_id',
        'responded_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'responded_at' => 'datetime',
        ];
    }
}
