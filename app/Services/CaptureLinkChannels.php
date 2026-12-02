<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Delivery;
use App\Models\Lease;
use App\Models\Organisation;

/** The channels a capture link may be sent on for one lease, as channel => recipient. */
final class CaptureLinkChannels
{
    /** @return array<string, string> */
    public function for(Lease $lease, mixed $email, mixed $phone): array
    {
        $channels = [];

        if (is_string($email) && $email !== '') {
            $channels[Delivery::CHANNEL_MAIL] = $email;
        }

        $whatsApp =
            (Organisation::query()->find($lease->organisation_id)?->settings['delivery']['whatsapp'] ?? false) === true;

        if (is_string($phone) && $phone !== '' && $whatsApp) {
            $channels[Delivery::CHANNEL_WHATSAPP] = $phone;
        }

        return $channels;
    }
}
