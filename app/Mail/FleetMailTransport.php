<?php

declare(strict_types=1);

namespace App\Mail;

use App\Contracts\Adapters\MailAdapterInterface;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;
use Throwable;

/**
 * Laravel's mailer over Fleet Mail (standards docs/mail-routing.md), so framework mail such as the
 * email-verification notice leaves the same way as the app's own sends: one instruction per recipient,
 * through the adapter that already holds the sender, provider and machine token.
 */
final class FleetMailTransport extends AbstractTransport
{
    public function __construct(
        private readonly MailAdapterInterface $mail,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        assert($original instanceof Message, 'Laravel always sends a Symfony Message.');

        $email = MessageConverter::toEmail($original);
        $attachments = array_values(array_map(static fn(DataPart $part): array => [
            'filename' => (string) $part->getFilename(),
            'content_type' => $part->getMediaType() . '/' . $part->getMediaSubtype(),
            'content' => base64_encode($part->getBody()),
        ], $email->getAttachments()));

        $html = $email->getHtmlBody();
        $html = is_string($html) ? $html : null;
        $text = $email->getTextBody();

        foreach ($message->getEnvelope()->getRecipients() as $recipient) {
            $this->sendTo($recipient, [
                'subject' => (string) $email->getSubject(),
                'text' => is_string($text) ? $text : strip_tags($html ?? ''),
                'html' => $html,
                'attachments' => $attachments,
            ]);
        }
    }

    /**
     * @param array{
     *     subject: string,
     *     text: string,
     *     html: string|null,
     *     attachments: list<array{filename: string, content_type: string, content: string}>
     * } $content
     */
    private function sendTo(Address $recipient, array $content): void
    {
        try {
            $this->mail->send([
                'idempotency_key' => (string) Str::uuid(),
                'to' => $recipient->getAddress(),
                ...$content,
            ]);
        } catch (Throwable $exception) {
            throw new TransportException(
                'Fleet Mail did not accept the message: ' . $exception->getMessage(),
                (int) $exception->getCode(),
                $exception,
            );
        }
    }

    #[\Override]
    public function __toString(): string
    {
        return 'fleet_mail';
    }
}
