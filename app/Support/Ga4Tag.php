<?php

declare(strict_types=1);

namespace App\Support;

use App\Support\Discoverability\PageCatalogue;

/**
 * GA4 for the public marketing pages only (standards docs/ga4-analytics.md). Renders nothing outside production,
 * on a noindex host or without a well-formed measurement ID, and loads Google's script only after consent.
 */
final class Ga4Tag
{
    public static function measurementId(): ?string
    {
        if (!app()->isProduction() || !PageCatalogue::indexable()) {
            return null;
        }

        $id = trim((string) config('services.ga4.measurement_id'));

        return preg_match('/^G-[A-Z0-9]{6,}$/', $id) === 1 ? $id : null;
    }

    /** The inline script behind the consent banner, without its tags so the CSP hash matches it exactly. */
    public static function script(string $id): string
    {
        return (
            "(function(){var k='propertytrail-analytics',b=document.getElementById('consent');"
            . "function load(){var s=document.createElement('script');s.async=true;"
            . "s.src='https://www.googletagmanager.com/gtag/js?id={$id}';document.head.appendChild(s);"
            . 'window.dataLayer=window.dataLayer||[];function gtag(){window.dataLayer.push(arguments)}'
            . "gtag('js',new Date());gtag('config','{$id}')}"
            . 'var c=null;try{c=window.localStorage.getItem(k)}catch(e){}'
            . "if(c==='yes'){load();return}if(c==='no'||!b){return}b.hidden=false;"
            . "b.addEventListener('click',function(e){var v=e.target.getAttribute('data-consent');if(!v){return}"
            . "try{window.localStorage.setItem(k,v)}catch(x){}b.hidden=true;if(v==='yes'){load()}})})();"
        );
    }

    /** Adds what the tag needs to a public page's policy; unchanged while there is no tag. */
    public static function contentSecurityPolicy(string $policy): string
    {
        $id = self::measurementId();

        if ($id === null) {
            return $policy;
        }

        $hash = "'sha256-" . base64_encode(hash('sha256', self::script($id), true)) . "'";

        return str_replace(
            ['script-src ', "img-src 'self' data:"],
            [
                "script-src {$hash} https://www.googletagmanager.com ",
                "img-src 'self' data: https://*.google-analytics.com https://www.googletagmanager.com",
            ],
            $policy,
        )
        . '; connect-src https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com';
    }
}
