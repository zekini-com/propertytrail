<?php

declare(strict_types=1);

namespace App\Support\Auth;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Zekini\GoogleSignIn\Sso\FleetSso;

/**
 * A single missed refresh of Fleet SSO's policy costs nothing, because the last good list stands, so it is a
 * warning (PTR-79). Repeated misses are an outage and are reported as errors again.
 */
final class QuietSsoPolicyOutage
{
    private const string KEY = 'fleet-sso:policy:unreachable';

    private const int THRESHOLD = 5;

    /** The scheduled check asks every five minutes, so an hour holds enough of them even with no visitors. */
    private const int WINDOW_SECONDS = 3600;

    /** False stops the default error report. */
    public function __invoke(ConnectionException $exception): bool
    {
        if (!str_contains($exception->getMessage(), FleetSso::url('/api/policy'))) {
            return true;
        }

        Cache::add(self::KEY, 0, self::WINDOW_SECONDS);

        if ((int) Cache::increment(self::KEY) >= self::THRESHOLD) {
            return true;
        }

        Log::warning('Fleet SSO policy refresh failed; the last good list stands.', [
            'error' => $exception->getMessage(),
        ]);

        return false;
    }
}
