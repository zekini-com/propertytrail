<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One line in the history of a reported problem. Entries are only ever added: they are never
 * edited or deleted, so the timeline shows what happened and in what order.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $capture_sign_off_id
 * @property string|null $issue_key
 * @property string $event
 * @property string $actor
 * @property int|null $actor_user_id
 * @property string|null $note
 * @property \Illuminate\Support\Carbon $occurred_at
 */
final class CaptureIssueEvent extends Model
{
    use BelongsToOrganisation;
    use OrganisationScoped;

    public const REPORTED = 'reported';
    public const TENANT_DISPUTED = 'tenant_disputed';
    public const STAFF_ACCEPTED = 'staff_accepted';
    public const STAFF_DISPUTED = 'staff_disputed';
    public const STAFF_PRE_EXISTING = 'staff_pre_existing';
    public const INFO_REQUESTED = 'info_requested';
    public const REPAIR_PLANNED = 'repair_planned';
    public const REPAIR_COMPLETED = 'repair_completed';
    public const ASSIGNED = 'assigned';
    public const RESOLVED = 'resolved';
    public const VERIFIED = 'verified';
    public const TENANT_NOTE_ACKNOWLEDGED = 'tenant_note_acknowledged';

    public const ACTOR_TENANT = 'tenant';
    public const ACTOR_STAFF = 'staff';

    public $timestamps = false;

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'capture_sign_off_id',
        'issue_key',
        'event',
        'actor',
        'actor_user_id',
        'note',
        'occurred_at',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('History entries are never edited.');
        });
        static::deleting(static function (): never {
            throw new LogicException('History entries are never deleted.');
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
