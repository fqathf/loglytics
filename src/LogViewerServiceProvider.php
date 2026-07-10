<?php

namespace Fqathf\Loglytics;

use Illuminate\Support\ServiceProvider;

class LogViewerServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot(): void
    {
        $this->registerRoutes();
        $this->registerConfig();
        $this->registerViews();
        $this->registerMigrations();
    }

    /**
     * Register routes for the package.
     *
     * @return void
     */
    protected function registerRoutes(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
    }

    /**
     * Register config for the package.
     *
     * @return void
     */
    protected function registerConfig(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/loglytics.php', 'loglytics');

        $this->publishes([
            __DIR__ . '/../config/loglytics.php' => config_path('loglytics.php'),
        ], 'loglytics-config');
    }

    /**
     * Register views for the package.
     *
     * @return void
     */
    protected function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'loglytics');

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/loglytics'),
        ], 'loglytics-views');
    }

    /**
     * Register migrations for the package.
     *
     * @return void
     */
    protected function registerMigrations(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../database/migrations/create_log_bug_statuses_table.php' => database_path('migrations/' . date('Y_m_d_His') . '_create_log_bug_statuses_table.php'),
            ], 'loglytics-migrations');

            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        }
    }
}
