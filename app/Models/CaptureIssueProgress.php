<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * How far staff have got fixing one acknowledged problem. It tracks the work, not liability,
 * and changes after countersignature without touching the signed record.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $capture_sign_off_id
 * @property string $issue_key
 * @property string $status
 * @property string|null $note
 * @property int|null $updated_by_user_id
 * @property \Illuminate\Support\Carbon $updated_at_step
 */
final class CaptureIssueProgress extends Model
{
    use BelongsToOrganisation;
    use OrganisationScoped;

    public const ASSIGNED = 'assigned';
    public const RESOLVED = 'resolved';
    public const VERIFIED = 'verified';

    /** The steps after acknowledgement, in the only order they can be taken. */
    public const STEPS = [self::ASSIGNED, self::RESOLVED, self::VERIFIED];

    protected $table = 'capture_issue_progress';

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'capture_sign_off_id',
        'issue_key',
        'status',
        'note',
        'updated_by_user_id',
        'updated_at_step',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'updated_at_step' => 'datetime',
        ];
    }
}
