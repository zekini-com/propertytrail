<?php

declare(strict_types=1);

namespace App\Support;

use Throwable;

/**
 * Which build of the app a browser is running, and which one the server now serves (standards
 * docs/reload-prompt.md). The bundle is committed and not built on deploy, so a commit hash baked in at build
 * time could never match the deployed one. The built shell names its hashed script and style files, so its
 * own hash changes exactly when the app a browser would load changes.
 */
final class SpaBuild
{
    public static function id(): string
    {
        try {
            $hash = hash_file('sha256', resource_path('spa/index.html'));
        } catch (Throwable) {
            $hash = false;
        }

        return is_string($hash) ? substr($hash, 0, 12) : 'unknown';
    }
}
