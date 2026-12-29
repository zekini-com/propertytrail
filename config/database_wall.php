<?php

declare(strict_types=1);

/*
 | zekini/database-wall (standards docs/database-wall.md): PostgreSQL row rules behind the organisation filter. Ships
 | off. Before turning it on a database administrator creates the role once, on the server and its standby; then
 | `php artisan ops:database-wall --install`.
 */
return [
    'enabled' => (bool) env('DB_WALL_ENABLED', false),

    // Roles are shared by every database on a server, so a staging copy names its own.
    'role' => env('DB_WALL_ROLE', 'propertytrail_walled'),

    'tables' => App\Support\DatabaseWall\WallTables::class,
    'reach' => App\Support\DatabaseWall\WallReach::class,

    'column' => 'organisation_id',
    'key_type' => 'bigint',

    'setting' => 'app.organisations',
    'policy' => 'database_wall',

    'schemas' => ['public'],

    // Empty means the default connection.
    'connections' => [],
];
