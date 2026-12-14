<?php

declare(strict_types=1);

/*
 | The weekly restore proof (standards docs/backup-and-restore.md section 2.1). bin/propertytrail-backup writes
 | the nightly archives and the box ships them to the bucket; `db:verify-restore` proves the newest one there.
 */
return [
    'archive_disk' => env('BACKUP_ARCHIVE_DISK', 's3'),
    'archive_prefix' => 'backups',
    'archive_password' => env('BACKUP_ARCHIVE_PASSWORD'),

    'verify_restore' => [
        // The archive is nightly, so anything older means the backup or the shipping has stopped.
        'max_archive_age_hours' => 48,
        // Tables a real restore must hold.
        'expected_tables' => ['migrations', 'users', 'organisations', 'properties', 'leases'],
    ],
];
