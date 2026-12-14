<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Where the browser opens its websocket (web/src/realtime.ts), handed over with the page at run time. Null while
 * Reverb is not this environment's broadcaster: a live screen then says it is offline instead of pretending.
 */
final class RealtimeConfig
{
    /**
     * @return array{key: string, host: string, port: int, scheme: string, path: string}|null
     */
    public static function forBrowser(): ?array
    {
        /** @var string|null $key */
        $key = config('broadcasting.connections.reverb.key');
        /** @var string|null $host */
        $host = config('broadcasting.connections.reverb.options.host');

        if (
            config('broadcasting.default') !== 'reverb'
            || !is_string($key)
            || $key === ''
            || !is_string($host)
            || $host === ''
        ) {
            return null;
        }

        return [
            'key' => $key,
            'host' => $host,
            'port' => (int) config('broadcasting.connections.reverb.options.port', 443),
            'scheme' => (string) config('broadcasting.connections.reverb.options.scheme', 'https'),
            'path' => '',
        ];
    }
}
