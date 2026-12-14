<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Zekini\RestoreFromProd\Scrub\DevEncryptionKey;
use Zekini\RestoreFromProd\Scrub\ScrubCoverage;

use function Pest\Laravel\artisan;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('s3');
    Http::fake(['alerts.test/*' => Http::response()]);
    config([
        'services.ops_alert.webhook_url' => 'https://alerts.test/hook',
        'restore-from-prod.scratch_database' => 'restore_check_propertytrail',
        'backup.archive_password' => 'secret',
    ]);
});

it('decides what happens to every table before a developer may hold a copy', function (): void {
    expect(ScrubCoverage::problems())->toBe([]);
});

it('fails loudly and publishes nothing without a scratch database', function (): void {
    config(['restore-from-prod.scratch_database' => '']);

    artisan('db:verify-restore')->assertFailed();

    Http::assertSent(static fn($request): bool => str_contains((string) $request['text'], 'restore proof failed'));
    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

it('refuses to use the application database as the scratch database', function (): void {
    config(['restore-from-prod.scratch_database' => (string) config('database.connections.pgsql.database')]);

    artisan('db:verify-restore')->assertFailed();
});

it('fails when the bucket holds no archive', function (): void {
    Storage::disk('s3')->put('backups/propertytrail-20261201T020500Z.env.enc', 'x');

    artisan('db:verify-restore')->expectsOutputToContain('No database archive is in the bucket')->assertFailed();
});

it('fails when the newest archive is older than two nights', function (): void {
    CarbonImmutable::setTestNow('2026-12-12 03:40:00 UTC');
    Storage::disk('s3')->put('backups/propertytrail-20261208T020500Z.sql.enc', 'x');
    Storage::disk('s3')->put('backups/propertytrail-20261209T020500Z.sql.enc', 'x');

    artisan('db:verify-restore')->expectsOutputToContain('hours old')->assertFailed();

    Http::assertSentCount(1);
});

it('fails when the newest archive does not decrypt, and leaves no working files', function (): void {
    CarbonImmutable::setTestNow('2026-12-12 03:40:00 UTC');
    Storage::disk('s3')->put('backups/propertytrail-20261212T020500Z.sql.enc', 'not an archive');

    artisan('db:verify-restore')->expectsOutputToContain('does not decrypt')->assertFailed();

    expect(is_dir(storage_path('app/restore-check')))->toBeFalse();
    expect(Storage::disk('s3')->allFiles('dev-snapshots'))->toBe([]);
});

it('runs the proof weekly on one server', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->sole(static fn($event): bool => str_contains((string) $event->command, 'db:verify-restore'));

    expect($event->expression)->toBe('40 5 * * 6');
    expect($event->timezone)->toBe('Africa/Johannesburg');
    expect($event->onOneServer)->toBeTrue();
});

it('gives a laptop the published key for the snapshot and never gives it to production', function (): void {
    expect(config('app.previous_keys'))->not->toContain(DevEncryptionKey::appKey());
});
