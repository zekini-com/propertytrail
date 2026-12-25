<?php

declare(strict_types=1);

namespace App\Support;

/** The shared footer line, `© <year> <owner> · v<version>`, as zekini/app-chrome writes it, for the app shell. */
final class SiteFooter
{
    public static function line(): string
    {
        return trim(html_entity_decode(strip_tags(view('chrome.footer')->render()), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
