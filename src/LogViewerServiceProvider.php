<?php

namespace Fqathf\Loglytics;

use Fqathf\Loglytics\Services\LogViewerService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class LogViewerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/loglytics.php', 'loglytics');

        $this->app->bind(LogViewerService::class, function () {
            return new LogViewerService();
        });
    }

    public function boot(): void
    {
        $this->publishAssets();
        $this->registerRoutes();
        $this->registerViews();
        $this->registerMigrations();
        $this->registerGate();
    }

    protected function publishAssets(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/loglytics.php' => config_path('loglytics.php'),
            ], 'loglytics-config');

            $this->publishes([
                __DIR__ . '/../resources/views' => resource_path('views/vendor/loglytics'),
            ], 'loglytics-views');

            $this->publishes([
                __DIR__ . '/../database/migrations/create_log_bug_statuses_table.php' => database_path('migrations/' . date('Y_m_d_His') . '_create_log_bug_statuses_table.php'),
            ], 'loglytics-migrations');
        }
    }

    protected function registerRoutes(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
    }

    protected function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'loglytics');
    }

    protected function registerMigrations(): void
    {
        if ($this->app->runningInConsole()) {
            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        }
    }

    /**
     * Register a deny-by-default fallback authorization gate if configured.
     * Users should define this gate in their AuthServiceProvider or AppServiceProvider:
     *
     *   Gate::define('viewLogViewer', function ($user) {
     *       return $user->isAdmin();
     *   });
     */
    protected function registerGate(): void
    {
        $config = config('loglytics.authorization', []);
        if (empty($config['enabled']) || empty($config['gate']) || !is_string($config['gate'])) {
            return;
        }

        $gateName = $config['gate'];

        if (!Gate::has($gateName)) {
            Gate::define($gateName, fn ($user = null) => false);
        }
    }
}
