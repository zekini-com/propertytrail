<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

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
}
