<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fails a Pest browser test on console.error and unhandled promise rejections (ZST-1467, PTR-73).
 *
 * Standard: standards docs/frontend-testing.md, "Console errors fail the test".
 *
 * pest-plugin-browser's own init script records only console.log and uncaught `error`
 * events into window.__pestBrowser. This middleware puts a second script FIRST in <head>
 * of every HTML response during a browser test, so it runs before the app's bundle and
 * catches errors raised on first load. It writes into the same window.__pestBrowser.jsErrors
 * list, so the plugin's own assertNoJavaScriptErrors() and assertNoSmoke() fail on them.
 *
 * Installed per test from the browser group's beforeEach in tests/Pest.php: the Laravel app
 * is rebuilt for every test, so a top-level call would find no app or a throwaway kernel.
 * Allowlist: tests/console-error-allowlist.php.
 *
 * Failed resource loads (a 404 image, a blocked script) are NOT caught: the browser
 * logs them itself without calling console.error. Use assertNoBrokenImages() for images.
 */
final class ConsoleErrorGuard
{
    /** Marker so the script is injected once per response. */
    private const MARKER = 'data-zekini-console-guard';

    /**
     * Push the guard onto the HTTP kernel the browser test server serves.
     */
    public static function install(): void
    {
        app(Kernel::class)->pushMiddleware(self::class);
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $contentType = (string) $response->headers->get('Content-Type', '');

        if (!str_contains($contentType, 'text/html')) {
            return $response;
        }

        $html = $response->getContent();

        if (!is_string($html) || str_contains($html, self::MARKER)) {
            return $response;
        }

        $script = '<script ' . self::MARKER . '>' . self::script(self::allowlist()) . '</script>';
        // A callback, not a replacement string: the script holds `$` and backslashes
        // (the allowlist is JSON) that preg_replace would read as references.
        $patched = preg_replace_callback(
            '/<head(\s[^>]*)?>/i',
            static fn(array $match): string => $match[0] . $script,
            $html,
            1,
            $count,
        );

        if ($count !== 1 || !is_string($patched)) {
            $patched = preg_replace_callback(
                '/<script\b/i',
                static fn(array $match): string => $script . $match[0],
                $html,
                1,
                $count,
            );

            if ($count !== 1 || !is_string($patched)) {
                throw new \RuntimeException(
                    'ConsoleErrorGuard: an HTML response has no <head> or <script> to put the guard in.',
                );
            }
        }

        $response->setContent($patched);

        return $response;
    }

    /**
     * Substrings of messages to ignore. Each entry in the allowlist file carries a
     * reason and a card; only the message is used here.
     *
     * @return list<string>
     */
    private static function allowlist(): array
    {
        $file = base_path('tests/console-error-allowlist.php');

        if (!is_file($file)) {
            return [];
        }

        /** @var list<array{message: string, reason: string, card: string}> $entries */
        $entries = require $file;

        return array_values(array_map(static fn(array $entry): string => $entry['message'], $entries));
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function script(array $allowed): string
    {
        $allowedJson = json_encode($allowed, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP);

        return <<<JS
            (function () {
                var allowed = {$allowedJson};
                window.__pestBrowser = window.__pestBrowser || { jsErrors: [], consoleLogs: [] };

                function show(value) {
                    try {
                        if (Object.prototype.toString.call(value) === '[object Error]') { return value.stack || value.message; }
                        if (value !== null && typeof value === 'object') { return JSON.stringify(value); }
                        return String(value);
                    } catch (e) {
                        return '[unprintable]';
                    }
                }

                function record(kind, message) {
                    for (var i = 0; i < allowed.length; i++) {
                        if (message.indexOf(allowed[i]) !== -1) { return; }
                    }
                    window.__pestBrowser.jsErrors.push({ message: kind + ': ' + message, filename: '', lineno: 0, colno: 0 });
                }

                var originalError = console.error;
                console.error = function () {
                    var parts = [];
                    for (var i = 0; i < arguments.length; i++) { parts.push(show(arguments[i])); }
                    record('console.error', parts.join(' '));
                    return originalError.apply(console, arguments);
                };

                window.addEventListener('unhandledrejection', function (e) {
                    var reason = e.reason;
                    record('unhandledrejection', show(reason));
                });
            })();
            JS;
    }
}
