<?php

use App\Models\AuthEvent;
use App\Services\Billing\EntitlementService;
use App\Services\DeliveryService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn() => app(EntitlementService::class)->flushOutbox())
    ->name('fleet-accounting-flush-billing-outbox')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::call(fn() => app(DeliveryService::class)->failLostPending())
    ->name('fail-lost-pending-deliveries')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('model:prune', ['--model' => [AuthEvent::class]])
    ->daily()
    ->timezone((string) config('app.business_timezone'));

// Saturday before dawn (03:40 UTC), after the 02:05 UTC nightly archive has been written and shipped.
Schedule::command('db:verify-restore')
    ->weeklyOn(6, '05:40')
    ->timezone((string) config('app.business_timezone'))
    ->onOneServer()
    ->withoutOverlapping();

// Off the hour on purpose: every app on the shared server starts its hourly jobs at :00 (ZST-1701).
Schedule::command('capture:send-reminders')->hourlyAt(12)->withoutOverlapping();

Schedule::command('register:import')->hourlyAt(23)->withoutOverlapping();

// Where people stop (standards docs/step-counts.md). The totals are for UTC days, so they are sent at 01:10 UTC, written
// as 03:10 here. The report is mailed on Mondays, and on the day after one with errors.
Schedule::command('steps:send')
    ->dailyAt('03:10')
    ->timezone((string) config('app.business_timezone'));
Schedule::command('steps:report --mail')
    ->dailyAt('07:30')
    ->timezone((string) config('app.business_timezone'));
