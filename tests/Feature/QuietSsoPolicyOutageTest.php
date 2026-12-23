<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Zekini\GoogleSignIn\Sso\FleetSso;

function ssoTimeout(string $url): ConnectionException
{
    return new ConnectionException("cURL error 28: Operation timed out for {$url}");
}

it('logs a single policy timeout as a warning, not an error', function (): void {
    Log::spy();

    report(ssoTimeout(FleetSso::url('/api/policy')));

    Log::shouldHaveReceived('warning')->once();
    Log::shouldNotHaveReceived('error');
});

it('reports an outage as an error although only the five-minute schedule asks', function (): void {
    Log::spy();

    foreach (range(1, 5) as $attempt) {
        report(ssoTimeout(FleetSso::url('/api/policy')));
        $this->travel(5)->minutes();
    }

    Log::shouldHaveReceived('warning')->times(4);
    Log::shouldHaveReceived('error')->once();
});

it('starts counting again after an hour', function (): void {
    Log::spy();

    foreach (range(1, 5) as $attempt) {
        report(ssoTimeout(FleetSso::url('/api/policy')));
        $this->travel(61)->minutes();
    }

    Log::shouldHaveReceived('warning')->times(5);
    Log::shouldNotHaveReceived('error');
});

it('leaves every other connection failure as an error', function (): void {
    Log::spy();

    report(ssoTimeout('https://example.test/api/other'));

    Log::shouldHaveReceived('error')->once();
    Log::shouldNotHaveReceived('warning');
});
