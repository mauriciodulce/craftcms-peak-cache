<?php

namespace MauricioDulce\PeakCache\Tests;

use CraftCms\Cms\License\LicenseInfoRefresh;
use CraftCms\Cms\Plugin\Testing\PluginTestCase;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakCache\PendingChanges;
use MauricioDulce\PeakCache\Plugin;

abstract class TestCase extends PluginTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(fn (string $model): string => 'CraftCms\\Cms\\Database\\Factories\\'.class_basename($model).'Factory');

        // Installing a plugin makes the next request call the Craft API.
        $this->app->make(LicenseInfoRefresh::class)->cancel();
        $this->app->usePublicPath(sys_get_temp_dir().'/peak-cache-tests-'.getmypid());
        File::ensureDirectoryExists(public_path());
        // Installing it is a change that removes every page.
        $this->app->make(PendingChanges::class)->flush();
        Plugin::getInstance()->getSettings()->setAttributes(['enabled' => true]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path());
        FakeGenerator::$answer = null;
        FakeGenerator::$calls = [];

        parent::tearDown();
    }
}
