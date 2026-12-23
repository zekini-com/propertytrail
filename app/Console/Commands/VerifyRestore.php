<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Backup\NewestArchive;
use App\Support\Backup\RestoreProofLog;
use App\Support\OpsAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;
use Zekini\RestoreFromProd\DumpRestorer;
use Zekini\RestoreFromProd\ScratchDatabase;
use Zekini\RestoreFromProd\Scrub\DevSnapshot;
use Zekini\RestoreFromProd\Scrub\Scrubber;

/**
 * The weekly restore proof, with the developer snapshot as its by-product (standards docs/backup-and-restore.md
 * sections 2.1, 3.2 and 3.6): one restore a week, not two.
 *
 *   newest archive in the bucket -> scratch database -> checked -> scrubbed -> dev-snapshots/latest.* -> emptied
 *
 * Any failure is loud (a non-zero exit and an operational alarm) and publishes nothing, so the last good
 * snapshot stays. The plain dump lives under the app's own storage and is removed on every exit, and the scratch
 * database, which holds production data until it is scrubbed, is always emptied again.
 */
final class VerifyRestore extends Command
{
    protected $signature = 'db:verify-restore';

    protected $description = 'Prove the newest backup restores, then publish the scrubbed developer snapshot';

    public function handle(DumpRestorer $restorer, Scrubber $scrubber, DevSnapshot $snapshot): int
    {
        $workDirectory = storage_path('app/restore-check');
        $scratch = null;

        try {
            $scratch = ScratchDatabase::configured();
            $archive = NewestArchive::find();
            $this->assertFresh($archive);

            File::deleteDirectory($workDirectory);
            File::ensureDirectoryExists($workDirectory, 0o700);

            $this->info("Restoring {$archive->path} into {$scratch->name()}.");

            $sql = $archive->decryptIn($workDirectory);
            File::deleteDirectory($workDirectory);

            $scratch->prepare();
            $error = $restorer->load($scratch->configuration(), $sql);
            unset($sql);

            if ($error !== null) {
                throw new RuntimeException("The restore failed: {$error}");
            }

            $this->assertRestored();
            $this->info('Restore proof passed.');
            RestoreProofLog::proven();

            $scrubber->run(ScratchDatabase::CONNECTION);
            $manifest = $snapshot->publish($scratch);

            RestoreProofLog::passed();
            $this->info('Published ' . DevSnapshot::LATEST . " ({$manifest->bytes} bytes).");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            RestoreProofLog::failed($exception->getMessage());
            OpsAlert::raise("The weekly restore proof failed, nothing was published: {$exception->getMessage()}");
            $this->error("Restore proof failed, nothing published: {$exception->getMessage()}");

            return self::FAILURE;
        } finally {
            File::deleteDirectory($workDirectory);

            if ($scratch instanceof ScratchDatabase) {
                $this->emptyQuietly($scratch);
            }
        }
    }

    private function assertFresh(NewestArchive $archive): void
    {
        $limit = (int) config('backup.verify_restore.max_archive_age_hours');

        if ($archive->ageInHours() > $limit) {
            throw new RuntimeException(
                "The newest archive in the bucket is {$archive->ageInHours()} hours old, over the {$limit} allowed.",
            );
        }
    }

    /** A restore that loaded without error but holds no schema or no migration rows proves nothing. */
    private function assertRestored(): void
    {
        $restored = DB::connection(ScratchDatabase::CONNECTION);

        /** @var list<string> $expected */
        $expected = config('backup.verify_restore.expected_tables', []);

        foreach ($expected as $table) {
            if (!$restored->getSchemaBuilder()->hasTable($table)) {
                throw new RuntimeException("The restored database has no {$table} table.");
            }
        }

        if ($restored->table('migrations')->count() === 0) {
            throw new RuntimeException('The restored database has no migration rows.');
        }
    }

    /** Emptying is cleanup, so its own failure is reported and never hides the result of the proof. */
    private function emptyQuietly(ScratchDatabase $scratch): void
    {
        try {
            $scratch->prepare();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
