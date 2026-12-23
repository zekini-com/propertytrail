<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * What the restore proof last did, for `ops:backup-health` (standards docs/backup-and-restore.md section 2.4). Kept
 * without an expiry, so an old pass still reads as old. A record that cannot be written is reported and never
 * changes the result of the proof.
 */
final class RestoreProofLog
{
    public const string LAST_VERIFIED_AT = 'backup.last_verified_restore_at';

    private const string LAST_RUN = 'backup.restore_proof';

    /** The archive restored and held real data, whatever happens to the developer snapshot afterwards. */
    public static function proven(): void
    {
        self::quietly(static fn(): bool => Cache::forever(self::LAST_VERIFIED_AT, now()->toIso8601String()));
    }

    /** The whole run finished, snapshot included. */
    public static function passed(): void
    {
        self::record('passed', null);
    }

    public static function failed(string $reason): void
    {
        self::record('failed', $reason);
    }

    public static function lastVerifiedAt(): ?string
    {
        /** @var string|null */
        return Cache::get(self::LAST_VERIFIED_AT);
    }

    /** @return array{status: string, at: string|null, reason: string|null} */
    public static function lastRun(): array
    {
        /** @var array{status: string, at: string|null, reason: string|null} */
        return Cache::get(self::LAST_RUN, ['status' => 'not_run', 'at' => null, 'reason' => null]);
    }

    private static function record(string $status, ?string $reason): void
    {
        self::quietly(static fn(): bool => Cache::forever(self::LAST_RUN, [
            'status' => $status,
            'at' => now()->toIso8601String(),
            'reason' => $reason,
        ]));
    }

    /** @param Closure(): bool $write */
    private static function quietly(Closure $write): void
    {
        try {
            $write();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
