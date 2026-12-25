<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\EnvironmentStamp;
use Illuminate\Mail\Events\MessageSending;

/** Outside production, framework mail on any mailer carries the environment label; Fleet Mail sends get it in the adapter. */
final class LabelOutgoingMail
{
    public function handle(MessageSending $event): void
    {
        $email = $event->message;
        $email->subject(EnvironmentStamp::tagged((string) $email->getSubject()));

        $text = $email->getTextBody();

        if (is_string($text)) {
            $email->text(EnvironmentStamp::text($text));
        }

        $html = $email->getHtmlBody();

        if (is_string($html)) {
            $email->html(EnvironmentStamp::html($html));
        }
    }
}
