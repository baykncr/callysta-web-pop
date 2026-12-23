<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram_pop.enabled' => false,
            'telegram_pop.settings_path' => storage_path('framework/testing/telegram-disabled.enc'),
        ]);
    }
}
