<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Concerns\OrganisationScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * A tenant's account-less access to capture photos for one lease and phase.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $lease_id
 * @property string $phase
 * @property string $token_hash
 * @property string|null $token_encrypted the plain token, encrypted, so a reminder can carry the link
 * @property string|null $sent_email the address staff sent the link to, encrypted, to prefill the tenant's copy
 * @property string|null $sent_phone the number the link went to by WhatsApp, encrypted
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property \Illuminate\Support\Carbon|null $last_used_at
 */
final class CaptureLink extends Model
{
    use BelongsToOrganisation;
    use OrganisationScoped;

    public const PHASES = ['incoming', 'interim', 'outgoing'];

    /** @var array<int, string> */
    protected $fillable = [
        'organisation_id',
        'lease_id',
        'phase',
        'token_hash',
        'token_encrypted',
        'sent_email',
        'sent_phone',
        'expires_at',
        'revoked_at',
        'last_used_at',
        'created_by_user_id',
    ];

    /** @var array<array-key, string> */
    protected $hidden = ['token_hash', 'token_encrypted', 'sent_email', 'sent_phone'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'sent_email' => 'encrypted',
            'sent_phone' => 'encrypted',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    /** WhatsApp can carry the copy: the link went to a number and the organisation has WhatsApp on. */
    public function canWhatsApp(): bool
    {
        if ($this->sent_phone === null || $this->sent_phone === '') {
            return false;
        }

        return (
            (Organisation::query()->find($this->organisation_id)?->settings['delivery']['whatsapp'] ?? false) === true
        );
    }

    public function maskedPhone(): string
    {
        return '•••• ' . substr((string) $this->sent_phone, -4);
    }

    public function isLive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** Stamps this visit, and records the tenant's first open of this link in their history. */
    public function markUsed(): void
    {
        $firstOpen = $this->last_used_at === null;
        $this->forceFill(['last_used_at' => now()])->save();

        if (!$firstOpen) {
            return;
        }

        AuditLog::query()->create([
            'organisation_id' => $this->organisation_id,
            'actor_user_id' => null,
            'auditable_type' => $this->getMorphClass(),
            'auditable_id' => $this->getKey(),
            'lease_id' => $this->lease_id,
            'event' => 'capture_link_opened',
            'new_values' => ['capture_link_id' => $this->id, 'phase' => $this->phase],
        ]);
    }

    public static function hash(#[\SensitiveParameter] string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
