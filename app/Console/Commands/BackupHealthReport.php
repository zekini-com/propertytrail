<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Backup\NewestArchive;
use App\Support\Backup\RestoreProofLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Zekini\RestoreFromProd\Scrub\DevSnapshot;
use Zekini\RestoreFromProd\Scrub\DevSnapshotManifest;

/**
 * Prints backup health as the fields the fleet contract names (standards docs/backup-and-restore.md section 2.4).
 * It reports and does not judge. An unreadable bucket is a failure with the reason, never zeros that would read as
 * "no archives".
 */
final class BackupHealthReport extends Command
{
    protected $signature = 'ops:backup-health';

    protected $description = 'Print backup health as the fleet contract fields, as JSON';

    public function handle(): int
    {
        try {
            $health = $this->health();
        } catch (Throwable $exception) {
            $this->error("Backup health could not be read: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $this->line(json_encode($health, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function health(): array
    {
        $disk = Storage::disk((string) config('backup.archive_disk'));
        $archives = NewestArchive::paths();
        $lastRun = RestoreProofLog::lastRun();

        return [
            'count' => count($archives),
            'dev_snapshot' => $this->devSnapshot($lastRun),
            'encrypted' => (string) config('backup.archive_password') !== '',
            'last_verified_restore_at' => RestoreProofLog::lastVerifiedAt(),
            'newest_at' => $archives === [] ? null : NewestArchive::find()->takenAt->toIso8601String(),
            'restore_proof' => $lastRun,
            'total_bytes' => array_sum(array_map($disk->size(...), $archives)),
        ];
    }

    /**
     * The snapshot is the proof's last step, so its last run is the proof's.
     *
     * @param  array{status: string, at: string|null, reason: string|null}  $lastRun
     * @return array<string, mixed>
     */
    private function devSnapshot(array $lastRun): array
    {
        $disk = Storage::disk((string) config('restore-from-prod.disk'));
        $manifest = $disk->exists(DevSnapshot::MANIFEST)
            ? DevSnapshotManifest::fromJson((string) $disk->get(DevSnapshot::MANIFEST))
            : null;

        return [
            'age_days' => $manifest?->ageInDays(),
            'bytes' => $manifest?->bytes,
            'created_at' => $manifest?->createdAt->toIso8601String(),
            'last_run' => [
                'at' => $lastRun['at'],
                'outcome' => $lastRun['status'] === 'passed' ? 'published' : $lastRun['status'],
                'reason' => $lastRun['reason'],
            ],
            'present' => $disk->exists(DevSnapshot::LATEST),
            'scrub_fingerprint' => $manifest?->scrubRules,
            'sha256' => $manifest?->sha256,
        ];
    }
}
