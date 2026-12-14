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

Schedule::command('capture:send-reminders')->hourly()->withoutOverlapping();

Schedule::command('register:import')->hourly()->withoutOverlapping();
