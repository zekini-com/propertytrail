<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Raises an operational alarm: always in the log, which the daily log sweep turns into a card (standards
 * docs/paging.md), and by email when an address is set (config/external_actors.php). It never throws, because the
 * thing that failed must still finish failing.
 */
final class OpsAlert
{
    public static function raise(string $message): void
    {
        Log::critical($message);

        self::email($message);
    }

    private static function email(string $message): void
    {
        $address = (string) config('services.ops_alert.email');

        if ($address === '') {
            return;
        }

        try {
            Mail::raw($message, static function (Message $mail) use ($address): void {
                $mail->to($address)->subject((string) config('app.name') . ' alert');
            });
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
