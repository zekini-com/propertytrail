<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Raises an operational alarm: always in the log, and on the ops webhook when one is set
 * (config/external_actors.php). It never throws, because the thing that failed must still finish failing.
 */
final class OpsAlert
{
    public static function raise(string $message): void
    {
        Log::critical($message);

        $url = (string) config('services.ops_alert.webhook_url');

        if ($url === '') {
            return;
        }

        try {
            Http::timeout(10)->post($url, ['text' => (string) config('app.name') . ': ' . $message]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
