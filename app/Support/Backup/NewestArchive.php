<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The newest nightly database archive in the bucket (bin/propertytrail-backup writes them, the box ships them),
 * and how to open it: the same openssl call the backup script encrypts with.
 */
final readonly class NewestArchive
{
    private const string PATTERN = '/propertytrail-(\d{8}T\d{6}Z)\.sql\.enc$/';

    private function __construct(
        public string $path,
        public CarbonImmutable $takenAt,
    ) {}

    /** @return list<string> every database archive in the bucket, oldest first */
    public static function paths(): array
    {
        $archives = array_values(array_filter(
            Storage::disk((string) config('backup.archive_disk'))->files((string) config('backup.archive_prefix')),
            static fn(string $path): bool => preg_match(self::PATTERN, $path) === 1,
        ));

        // The date in the name sorts as text, so the last one is the newest.
        sort($archives);

        return $archives;
    }

    public static function find(): self
    {
        $archives = self::paths();

        if ($archives === []) {
            throw new RuntimeException('No database archive is in the bucket.');
        }

        $newest = $archives[count($archives) - 1];

        $matches = [];
        preg_match(self::PATTERN, $newest, $matches);
        $takenAt = CarbonImmutable::createFromFormat('Ymd\THis\Z', $matches[1] ?? '', 'UTC');

        if (!$takenAt instanceof CarbonImmutable) {
            throw new RuntimeException("The archive name {$newest} carries no readable date.");
        }

        return new self($newest, $takenAt);
    }

    public function ageInHours(): int
    {
        return (int) $this->takenAt->diffInHours(CarbonImmutable::now('UTC'), true);
    }

    /** The plain SQL of the archive. The working files live in $directory, which the caller removes. */
    public function decryptIn(string $directory): string
    {
        $password = (string) config('backup.archive_password');

        if ($password === '') {
            throw new RuntimeException('BACKUP_ARCHIVE_PASSWORD is not set, so the archive cannot be opened.');
        }

        $stream = Storage::disk((string) config('backup.archive_disk'))->readStream($this->path);

        if (!is_resource($stream)) {
            throw new RuntimeException("The archive {$this->path} could not be read from the bucket.");
        }

        File::put("{$directory}/archive.enc", (string) stream_get_contents($stream));
        fclose($stream);

        $result = Process::env(['BACKUP_PASSPHRASE' => $password])->timeout(600)->run([
            'openssl',
            'enc',
            '-d',
            '-aes-256-cbc',
            '-pbkdf2',
            '-iter',
            '200000',
            '-pass',
            'env:BACKUP_PASSPHRASE',
            '-in',
            "{$directory}/archive.enc",
            '-out',
            "{$directory}/dump.sql",
        ]);

        if (!$result->successful()) {
            throw new RuntimeException("The archive {$this->path} does not decrypt.");
        }

        return File::get("{$directory}/dump.sql");
    }
}
