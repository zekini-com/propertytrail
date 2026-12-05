<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Puts the resolved theme on <html data-theme> before first paint (standards docs/theme.md §1-§2).
 * The saved `propertytrail-theme` choice wins; otherwise the OS preference, followed live while nothing is saved.
 * PropertyTrail has one (light) palette today: this is the hook a dark palette will hang from.
 */
final class ThemeBoot
{
    public const SCRIPT = "(function(){var d=document.documentElement,k='propertytrail-theme',m=window.matchMedia?window.matchMedia('(prefers-color-scheme: dark)'):null;function saved(){try{var t=window.localStorage.getItem(k);return t==='light'||t==='dark'?t:null}catch(e){return null}}function apply(){d.setAttribute('data-theme',saved()||(m&&m.matches?'dark':'light'))}apply();if(m&&m.addEventListener){m.addEventListener('change',function(){if(!saved()){apply()}})}})();";

    public static function tag(): string
    {
        return '<script>' . self::SCRIPT . '</script>';
    }

    /** The CSP source that lets exactly this script run on a page that forbids inline script. */
    public static function hashSource(): string
    {
        return "'sha256-" . base64_encode(hash('sha256', self::SCRIPT, true)) . "'";
    }
}
