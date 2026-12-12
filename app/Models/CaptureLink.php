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

    /** The tenant's email on file: the address staff sent the link to, else the register's address for the lease's tenant. */
    public function emailOnFile(): ?string
    {
        if (is_string($this->sent_email) && $this->sent_email !== '') {
            return $this->sent_email;
        }

        /** @var int|null $tenantId */
        $tenantId = Lease::query()->withoutGlobalScopes()->find($this->lease_id)?->register_tenant_id;
        $email = $tenantId === null
            ? null
            : RegisterTenant::query()->withoutGlobalScopes()->whereNull('gone_at')->find($tenantId)?->email;

        return is_string($email) && $email !== '' ? $email : null;
    }

    /** Where the signed copy goes: the address the tenant typed, else the one on file. */
    public function copyAddress(string $typed): string
    {
        return $typed !== '' ? $typed : (string) $this->emailOnFile();
    }

    /** The copy's address as the tenant's screen shows it: as typed, else masked. */
    public function copyAddressShown(string $typed): ?string
    {
        return $typed !== '' ? $typed : $this->maskedEmail();
    }

    /** The address on file with most of the name hidden, for the tenant's screen. */
    public function maskedEmail(): ?string
    {
        $email = $this->emailOnFile();

        if ($email === null) {
            return null;
        }

        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1) . '•••@' . $domain;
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
