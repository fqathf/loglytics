<?php

namespace Fqathf\Loglytics;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class LogViewerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerConfig();
        $this->registerRoutes();
        $this->registerViews();
        $this->registerMigrations();
        $this->registerGate();
    }

    protected function registerConfig(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/loglytics.php', 'loglytics');

        $this->publishes([
            __DIR__ . '/../config/loglytics.php' => config_path('loglytics.php'),
        ], 'loglytics-config');
    }

    protected function registerRoutes(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
    }

    protected function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'loglytics');

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/loglytics'),
        ], 'loglytics-views');
    }

    protected function registerMigrations(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../database/migrations/create_log_bug_statuses_table.php' => database_path('migrations/' . date('Y_m_d_His') . '_create_log_bug_statuses_table.php'),
            ], 'loglytics-migrations');

            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        }
    }

    /**
     * Register authorization gate if configured.
     * Users can define this gate in their AuthServiceProvider:
     *
     *   Gate::define('viewLogViewer', function ($user) {
     *       return $user->isAdmin();
     *   });
     */
    protected function registerGate(): void
    {
        $config = config('loglytics.authorization', []);
        if (empty($config['enabled']) || empty($config['gate'])) return;

        $gateName = $config['gate'];

        if (!Gate::has($gateName)) {
            // Deny by default — user MUST define this gate in AuthServiceProvider
            Gate::define($gateName, fn($user) => false);
        }
    }
}
