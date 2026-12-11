<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Tests;

use Illuminate\Support\Facades\Schema;
use Statamic\Eloquent\ServiceProvider;

abstract class DatabaseTestCase extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [...parent::getPackageProviders($app), ServiceProvider::class];
    }

    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $config = require __DIR__ . '/../vendor/statamic/eloquent-driver/config/eloquent-driver.php';
        $config['form_submissions']['driver'] = 'eloquent';
        $app['config']->set('statamic.eloquent-driver', $config);
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('form_submissions')) {
            $path = __DIR__ . '/../vendor/statamic/eloquent-driver/database/migrations/';
            foreach (['2024_03_07_100000_create_form_submissions_table.php', '2024_05_15_100000_modify_form_submissions_id.php'] as $file) {
                $migration = require $path . $file;
                $migration->up();
            }
        }
    }
}
