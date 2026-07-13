<?php

namespace Fqathf\Loglytics\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Fqathf\Loglytics\LogViewerServiceProvider;

abstract class TestCase extends BaseTestCase
{
    protected string $testStoragePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testStoragePath = sys_get_temp_dir() . '/loglytics-test-' . uniqid();
        mkdir($this->testStoragePath, 0755, true);
        mkdir($this->testStoragePath . '/logs', 0755, true);

        $this->app['config']->set('loglytics.log_path', $this->testStoragePath . '/logs');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->testStoragePath)) {
            $this->recursiveDelete($this->testStoragePath);
        }

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [LogViewerServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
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
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    protected function createFakeLog(string $filename, string $content): string
    {
        $path = $this->testStoragePath . '/logs/' . $filename;
        file_put_contents($path, $content);
        return $path;
    }

    protected function createTestUser(): \App\Models\User
    {
        return \App\Models\User::create([
            'name' => 'Test User',
            'email' => 'test-' . Str::random(8) . '@example.com',
            'password' => bcrypt('password'),
        ]);
    }

    protected function recursiveDelete(string $directory): void
    {
        $files = array_diff(scandir($directory), ['.', '..']);
        foreach ($files as $file) {
            $path = $directory . DIRECTORY_SEPARATOR . $file;
            is_dir($path) ? $this->recursiveDelete($path) : @unlink($path);
        }
        @rmdir($directory);
    }
}
