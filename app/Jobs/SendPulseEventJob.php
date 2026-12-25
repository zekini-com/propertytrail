<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\EnvironmentStamp;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/**
 * One app event for Pulse. A failure is dropped: telemetry is never worth a retry storm.
 * The key goes in a header, never in the URL.
 */
final class SendPulseEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param  array<string, mixed>  $properties */
    public function __construct(
        public readonly string $name,
        public readonly array $properties,
        public readonly string $userRef,
        public readonly string $occurredAt,
    ) {}

    public function handle(): void
    {
        $base = rtrim((string) config('pulse-sdk.base_url'), '/');

        Http::timeout(5)
            ->acceptJson()
            ->withToken((string) config('pulse-sdk.write_key'))
            ->post($base . '/api/events', [
                'name' => $this->name,
                'properties' => [...$this->properties, ...EnvironmentStamp::fields()],
                'external_user_id' => $this->userRef,
                'occurred_at' => $this->occurredAt,
            ])
            ->throw();
    }
}
