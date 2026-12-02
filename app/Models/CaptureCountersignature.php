<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * The landlord's countersignature on one tenant sign-off. Never updated: it binds the
 * tenant's content hash and every response given, so a later change needs a new sign-off.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $capture_sign_off_id
 * @property int|null $signer_user_id
 * @property string $signer_name
 * @property string $signature_image
 * @property string $content_hash
 * @property string $responses_hash
 * @property \Illuminate\Support\Carbon $signed_at
 */
final class CaptureCountersignature extends Model
{
    use BelongsToOrganisation;
    use OrganisationScoped;

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'capture_sign_off_id',
        'signer_user_id',
        'signer_name',
        'signature_image',
        'content_hash',
        'responses_hash',
        'signed_at',
    ];

    /** @var array<array-key, string> */
    protected $hidden = ['signature_image'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
        ];
    }
}
