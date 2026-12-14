import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/** Where the browser opens its websocket. The server hands it over at run time, never a build-time value. */
export interface RealtimeConfig {
    key: string;
    host: string;
    port: number;
    scheme: string;
    path: string;
}

function xsrfToken(): string {
    const match = /(?:^|;\s*)XSRF-TOKEN=([^;]+)/.exec(document.cookie);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * The one way this app opens its websocket (standards docs/websocket-broadcasting.md). A screen that shows
 * live data listens here and never refreshes on a timer. Private channels sign in with the session cookie.
 * Call it only with a config the server sent: an empty key cannot connect.
 */
export function createEcho(config: RealtimeConfig) {
    return new Echo({
        broadcaster: 'reverb',
        Pusher,
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        wsPath: config.path,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/api/broadcasting/auth',
        auth: { headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() } },
    });
}
