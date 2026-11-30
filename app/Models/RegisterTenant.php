<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * A tenant on a current or upcoming lease, as Fleet Accounting shares them. Not Auditable on purpose: the
 * trail would copy the email and phone. When the tenant leaves the register their contacts are removed.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $company_id
 * @property int $record_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property \Illuminate\Support\Carbon|null $gone_at
 */
final class RegisterTenant extends Model
{
    use BelongsToOrganisation;
    use OrganisationScoped;

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'company_id',
        'record_id',
        'name',
        'email',
        'phone',
        'gone_at',
    ];

    /** @var array<array-key, string> */
    protected $hidden = ['email', 'phone'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'gone_at' => 'datetime',
        ];
    }
}
