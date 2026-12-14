<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('keeps the application default in UTC and the business timezone in South Africa', function (): void {
    expect(config('app.timezone'))->toBe('UTC')->and(config('app.business_timezone'))->toBe('Africa/Johannesburg');
});

it('runs every wall-clock schedule in the business timezone', function (): void {
    $wallClock = collect(app(Schedule::class)->events())
        ->filter(
            // A fixed hour in the cron expression means the entry runs at a time of day a person would name.
            fn(Event $event): bool => preg_match('/^\S+ \d+ /', $event->expression) === 1,
        );

    expect($wallClock)->not->toBeEmpty();

    $wallClock->each(function (Event $event): void {
        expect((string) $event->timezone)->toBe('Africa/Johannesburg', (string) $event->command);
    });
});
