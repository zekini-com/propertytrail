<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\Adapters\MailAdapterInterface;
use App\Models\CaptureSignOff;
use App\Models\Lease;
use App\Models\Organisation;
use App\Models\Property;
use Throwable;

/**
 * Tells the organisation's staff, by email with the signed PDF, that a tenant has signed, and
 * what needs their attention. A failed send never undoes the signature.
 */
final class CaptureSignOffStaffNotice
{
    public function __construct(
        private readonly MailAdapterInterface $mail,
        private readonly CaptureSignOffCopy $copies,
    ) {}

    public function send(CaptureSignOff $signOff): void
    {
        $organisation = Organisation::query()->find($signOff->organisation_id);

        if ($organisation === null) {
            return;
        }

        $lease = Lease::query()->findOrFail($signOff->lease_id);
        $property = Property::query()->findOrFail($lease->property_id);
        $reasons = $signOff->attentionReasons();
        $where = (string) $property->getAttribute('name');

        $text =
            "{$signOff->signer_name} signed the {$signOff->phase} record for {$where}.\n"
            . 'Reference '
            . $signOff->reference()
            . ".\n\n"
            . (
                $reasons === []
                    ? "Nothing was flagged. The signature records the tenant's own observations; it is not the landlord's agreement.\n"
                    : "Needs attention:\n- "
                    . implode("\n- ", $reasons)
                    . "\n\nThe signature records the tenant's own observations; it is not the landlord's agreement.\n"
            );

        $attachment = [[
            'filename' => $signOff->reference() . '.pdf',
            'content_type' => 'application/pdf',
            'content' => base64_encode($this->copies->render($signOff)),
        ]];

        foreach ($organisation->users()->get() as $user) {
            try {
                $this->mail->send([
                    'idempotency_key' => 'signoff-staff-' . $signOff->id . '-' . $user->id,
                    'to' => $user->email,
                    'subject' =>
                        match (true) {
                            $signOff->position() === CaptureSignOff::POSITION_DISPUTES
                                => 'Tenant disputes the record: ',
                            $signOff->hasTenantNote() => 'Tenant disagreement or comment: ',
                            $reasons !== [] => 'Signed, needs attention: ',
                            default => 'Signed: ',
                        } . $where,
                    'text' => $text,
                    'attachments' => $attachment,
                ]);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
