<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Zekini\DatabaseWall\Policies;

abstract class TestCase extends BaseTestCase
{
    /**
     * zekini/app-chrome labels every non-production APP_ENV, `testing` included, so a test reads what production
     * sends; EnvironmentLabelTest turns the label on itself. The other two keys drop a developer's own .env label.
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.env' => 'production', 'app-chrome.environment' => null, 'app-chrome.data' => null]);
    }

    /**
     * `DB_WALL_ENABLED=true` runs the whole suite with the database wall up. The rules are installed once, after the
     * first migration, and committed so every later test meets them.
     *
     * @return array<class-string, int>
     */
    #[\Override]
    protected function setUpTraits()
    {
        $wasMigrated = RefreshDatabaseState::$migrated;
        $uses = parent::setUpTraits();

        if (
            !$wasMigrated
            && RefreshDatabaseState::$migrated
            && isset($uses[RefreshDatabase::class])
            && config('database_wall.enabled') === true
        ) {
            app(Policies::class)->install();

            $connection = DB::connection();
            $connection->commit();
            $connection->beginTransaction();
        }

        return $uses;
    }
}
