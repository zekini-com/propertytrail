<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Raises an operational alarm: always in the log, by email when an address is set, and on the ops webhook when one is
 * set (config/external_actors.php). It never throws, because the thing that failed must still finish failing.
 */
final class OpsAlert
{
    public static function raise(string $message): void
    {
        Log::critical($message);

        self::email($message);
        self::post($message);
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

    private static function post(string $message): void
    {
        $url = (string) config('services.ops_alert.webhook_url');

        if ($url === '') {
            return;
        }

        try {
            Http::timeout(10)->post($url, [
                'text' => EnvironmentStamp::tagged((string) config('app.name') . ': ' . $message),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
