<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\Adapters\MailAdapterInterface;
use App\Contracts\Adapters\WhatsAppAdapterInterface;
use App\Models\CaptureLink;
use App\Models\CaptureSignOff;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Once staff have answered the problems and countersigned, sends the tenant the final countersigned
 * record by email and WhatsApp, on the address and number their capture link went to. It is in
 * addition to the copy they got when they signed, which is not changed. A failed send never undoes
 * the countersignature.
 */
final class CaptureCountersignedTenantNotice
{
    public function __construct(
        private readonly MailAdapterInterface $mail,
        private readonly WhatsAppAdapterInterface $whatsApp,
        private readonly CaptureSignOffCopy $copies,
    ) {}

    public function send(CaptureSignOff $signOff): void
    {
        $link = $signOff->capture_link_id === null ? null : CaptureLink::query()->find($signOff->capture_link_id);

        if ($link === null) {
            return;
        }

        $property = (string) ($signOff->content['property_name'] ?? '');

        if ($link->sent_email !== null && $link->sent_email !== '') {
            try {
                $this->mail->send([
                    'idempotency_key' => 'signoff-final-' . $signOff->id . '-' . sha1(strtolower($link->sent_email)),
                    'to' => $link->sent_email,
                    'subject' => 'Final countersigned inspection record: ' . $property,
                    'text' =>
                        "The landlord has answered the problems in your signed record and countersigned it.\n"
                            . "The final countersigned record is attached. Reference {$signOff->reference()}.\n"
                            . 'The copy you received when you signed is unchanged.',
                    'attachments' => [[
                        'filename' => $signOff->reference() . '-final-countersigned.pdf',
                        'content_type' => 'application/pdf',
                        'content' => base64_encode($this->copies->render($signOff)),
                    ]],
                ]);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if ($link->canWhatsApp()) {
            $url = URL::temporarySignedRoute('capture.sign-off.shared-copy', now()->addDays(7), [
                'signOff' => $signOff->id,
            ]);

            try {
                $this->whatsApp->sendMessage(
                    'signoff-final-wa-' . $signOff->id . '-' . sha1((string) $link->sent_phone),
                    (string) $link->sent_phone,
                    'The final countersigned inspection record '
                    . $signOff->reference()
                    . ' is ready. Open it here (private link, 7 days): '
                    . $url,
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
