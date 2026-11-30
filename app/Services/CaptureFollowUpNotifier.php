<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\Adapters\PushAdapterInterface;
use App\Contracts\Adapters\WhatsAppAdapterInterface;
use App\Models\CaptureLink;
use App\Models\CaptureReminder;
use Throwable;

/**
 * Tells a tenant, on the channel they chose when they set up notifications, that a person has asked for more
 * photos on their capture link. A send accepted by Push or WhatsApp is not proof of delivery.
 */
final class CaptureFollowUpNotifier
{
    public const CHANNEL_PUSH = 'push';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public function __construct(
        private readonly PushAdapterInterface $push,
        private readonly WhatsAppAdapterInterface $whatsApp,
    ) {}

    /** The channel used, or null when the tenant has none, the link cannot carry a message, or the send failed. */
    public function notify(CaptureLink $link, string $key, string $body): ?string
    {
        $reminder = CaptureReminder::findFor($link);

        if ($reminder === null || $link->token_encrypted === null || !$link->isLive()) {
            return null;
        }

        $channel = $this->channel($reminder);

        if ($channel === null) {
            return null;
        }

        $url = CaptureLinkService::url((string) $link->token_encrypted);

        try {
            $this->send($reminder, $channel, $key, $body, $url);
        } catch (Throwable $exception) {
            // Only the class: the message carries the tenant's link.
            $reminder->audit('capture_follow_up_failed', ['channel' => $channel, 'error' => $exception::class]);

            return null;
        }

        $reminder->audit('capture_follow_up_sent', ['channel' => $channel]);

        return $channel;
    }

    private function channel(CaptureReminder $reminder): ?string
    {
        if ($reminder->push_subscribed_at !== null) {
            return self::CHANNEL_PUSH;
        }

        return $reminder->fallback_at === null ? null : self::CHANNEL_WHATSAPP;
    }

    private function send(CaptureReminder $reminder, string $channel, string $key, string $body, string $url): void
    {
        if ($channel === self::CHANNEL_WHATSAPP) {
            $this->whatsApp->sendMessage($key, (string) $reminder->fallback_recipient, $body . ' ' . $url);

            return;
        }

        $this->push->notifyParticipant($key, $reminder->participantReference(), 'More photos needed', $body, $url);
    }
}
