<?php

declare(strict_types=1);

namespace App\Support;

final class PublicPage
{
    /**
     * @param string|null $nonce allows the page's own inline script that carries it
     *
     * @return array<string, string>
     */
    public static function headers(?string $nonce = null): array
    {
        return [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => ErrorReporterTag::contentSecurityPolicy(PulseBrowser::contentSecurityPolicy(Ga4Tag::contentSecurityPolicy(
                "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; script-src "
                . ThemeBoot::hashSource()
                . ($nonce === null ? '' : " 'nonce-{$nonce}'")
                . "; manifest-src 'self'; base-uri 'none'; frame-ancestors 'none'",
            ))),
        ];
    }
}
