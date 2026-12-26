<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The browser error reporter (standards docs/frontend-testing.md, "Prod console errors become cards"):
 * public/js/console-error-reporter.js posts each error to /client-errors. First in the head, so it also catches a
 * bundle that fails to start. Production only: tests fail on console errors themselves.
 */
final class ErrorReporterTag
{
    public static function tag(): string
    {
        return app()->isProduction() ? '<script src="/js/console-error-reporter.js"></script>' : '';
    }

    /** The page with the reporter first in its <head>, or the page untouched. */
    public static function inject(string $html): string
    {
        return preg_replace('/<head\b[^>]*>/i', '$0' . self::tag(), $html, 1) ?? $html;
    }

    /** Lets a page that forbids scripts and requests load the reporter and send what it finds. */
    public static function contentSecurityPolicy(string $policy): string
    {
        if (self::tag() === '') {
            return $policy;
        }

        foreach (['script-src', 'connect-src'] as $directive) {
            $policy = str_contains($policy, $directive . ' ')
                ? str_replace($directive . ' ', $directive . " 'self' ", $policy)
                : $policy . "; {$directive} 'self'";
        }

        return $policy;
    }
}
