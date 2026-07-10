<?php

namespace Fqathf\Loglytics\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Fqathf\Loglytics\LogViewerServiceProvider;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [LogViewerServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('loglytics.route.prefix', 'log-viewer');
        $app['config']->set('loglytics.route.middleware', ['web']);
        $app['config']->set('loglytics.authorization.enabled', false);
        $app['config']->set('loglytics.cache.enabled', false);
        $app['config']->set('loglytics.database.user_model', \App\Models\User::class);
        $app['config']->set('loglytics.database.table_name', 'log_bug_statuses');
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}
