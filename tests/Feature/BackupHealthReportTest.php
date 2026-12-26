<?php

declare(strict_types=1);

use App\Support\Backup\RestoreProofLog;
use App\Support\OpsAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Zekini\RestoreFromProd\Scrub\DevSnapshot;

use function Pest\Laravel\artisan;

beforeEach(function (): void {
    Storage::fake('s3');
    Cache::flush();
    CarbonImmutable::setTestNow('2026-12-26 03:40:00 UTC');
    config(['backup.archive_password' => 'secret', 'restore-from-prod.disk' => 's3']);
});

/** @return array<string, mixed> */
function backupHealth(): array
{
    expect(Artisan::call('ops:backup-health'))->toBe(0);

    return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
}

it('reports the archives, the proof and the snapshot', function (): void {
    Storage::disk('s3')->put('backups/propertytrail-20261225T000501Z.sql.enc', 'abc');
    Storage::disk('s3')->put('backups/propertytrail-20261226T000501Z.sql.enc', 'defgh');
    Storage::disk('s3')->put('backups/propertytrail-20261226T000501Z.env.enc', 'not counted');
    Storage::disk('s3')->put(DevSnapshot::LATEST, 'dump');
    Storage::disk('s3')->put(DevSnapshot::MANIFEST, json_encode([
        'bytes' => 4,
        'created_at' => '2026-12-19T03:40:00Z',
        'sha256' => 'digest',
    ]));
    RestoreProofLog::proven();
    RestoreProofLog::passed();

    $health = backupHealth();

    expect($health)->toMatchArray([
        'count' => 2,
        'encrypted' => true,
        'last_verified_restore_at' => '2026-12-26T03:40:00+00:00',
        'newest_at' => '2026-12-26T00:05:01+00:00',
        'restore_proof' => ['status' => 'passed', 'at' => '2026-12-26T03:40:00+00:00', 'reason' => null],
        'total_bytes' => 8,
    ]);
    expect($health['dev_snapshot'])->toMatchArray([
        'age_days' => 7,
        'present' => true,
        'last_run' => ['at' => '2026-12-26T03:40:00+00:00', 'outcome' => 'published', 'reason' => null],
    ]);
});

it('says the restore was never proven when it was not', function (): void {
    expect(backupHealth())->toMatchArray([
        'count' => 0,
        'last_verified_restore_at' => null,
        'newest_at' => null,
        'restore_proof' => ['status' => 'not_run', 'at' => null, 'reason' => null],
    ]);
});

it('records a failed proof with its reason and keeps the last pass', function (): void {
    Cache::forever(RestoreProofLog::LAST_VERIFIED_AT, '2026-12-19T03:40:00+00:00');
    config(['restore-from-prod.scratch_database' => 'restore_check_propertytrail']);

    artisan('db:verify-restore')->assertFailed();

    expect(backupHealth())->toMatchArray([
        'last_verified_restore_at' => '2026-12-19T03:40:00+00:00',
        'restore_proof' => [
            'status' => 'failed',
            'at' => '2026-12-26T03:40:00+00:00',
            'reason' => 'No database archive is in the bucket.',
        ],
    ]);
});

it('emails an operational alarm and still logs it when the mail fails', function (): void {
    config(['services.ops_alert.email' => 'ops@example.test']);
    Log::spy();

    OpsAlert::raise('Something broke');

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount(1);
    expect($sent[0]->getEnvelope()->getRecipients()[0]->getAddress())->toBe('ops@example.test');
    expect($sent[0]->getOriginalMessage()->getTextBody())->toBe('Something broke');

    Mail::shouldReceive('raw')->andThrow(new RuntimeException('mail is down'));
    OpsAlert::raise('Something else broke');

    Log::shouldHaveReceived('critical')->with('Something broke')->once();
    Log::shouldHaveReceived('critical')->with('Something else broke')->once();
});
