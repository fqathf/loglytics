# Loglytics

<!-- placeholder, update after publishing to Packagist -->
[![Latest Stable Version](https://img.shields.io/packagist/v/fqathf/loglytics?label=stable&style=flat-square)](https://packagist.org/packages/fqathf/loglytics)
[![Build Status](https://img.shields.io/github/actions/workflow/status/fqathf/loglytics/tests.yml?branch=master&label=tests&style=flat-square)](https://github.com/fqathf/loglytics/actions/workflows/tests.yml)
[![License](https://img.shields.io/github/license/fqathf/loglytics?style=flat-square)](https://github.com/fqathf/loglytics/blob/master/LICENSE)
[![PHP Version](https://img.shields.io/packagist/php-v/fqathf/loglytics?style=flat-square)](https://packagist.org/packages/fqathf/loglytics)

A lightweight and powerful **Crashlytics-like** log viewer package for Laravel. Parse, track, and manage your Laravel application logs with a clean standalone UI.

## Features

- **Crashlytics-style Error Grouping** — Automatically groups log entries by exception type (including SQLSTATE & Monolog 3 ISO-8601 logs)
- **Bug Status Tracking** — Mark occurrences as `solved` or `open` with notes and solver attribution
- **Batched Bulk Status Updates** — Select and update multiple entries in a single database transaction
- **PSR-3 Level Filtering** — Filter dashboard, detail view, and CSV exports by `EMERGENCY`, `ALERT`, `CRITICAL`, `ERROR`, `WARNING`, `NOTICE`, `INFO`, `DEBUG`
- **Date Range Filtering** — Preset ranges (1 day, 3 days, 1 week, 1–6 months, all) or custom calendar ranges propagated across views
- **Severity, Trend & Crash-free Analysis** — Live dark/light charts with daily crash-free rate and stacked event trends
- **Safe CSV Export** — Export filtered logs to UTF-8 CSV with spreadsheet formula-injection protection
- **Dark Mode** — Instant flash-free dark/light theme toggle (respects system preference & persists in `localStorage`)
- **Smart Caching** — Parsed results cached with automatic file-change & version-based invalidation across all Laravel cache drivers without flushing app cache
- **Standalone Pure CSS UI** — Zero CSS framework conflicts with your host admin panel
- **Middleware Authorization** — Fail-closed Gate or allow-list authorization middleware (compatible with `route:cache` and session auth)
- **UUID & Integer User Support** — Full support for both integer and UUID user primary keys
- **Rate Limiting** — Built-in rate limiting on write operations
- **Supports Laravel 12 & 13** (Laravel 13 requires PHP ^8.3)

## Requirements

- **PHP** ^8.2 (PHP ^8.3 for Laravel 13)
- **Laravel** ^12.0 | ^13.0
- **SQLite, MySQL, or PostgreSQL** (for bug status tracking)

## Installation

```bash
composer require fqathf/loglytics
```

The service provider is auto-discovered. Run migrations:

```bash
php artisan migrate
```

### Optional: Publish Assets

```bash
# Publish config only
php artisan vendor:publish --tag=loglytics-config

# Publish views (to customize UI)
php artisan vendor:publish --tag=loglytics-views

# Publish migrations (to customize table)
php artisan vendor:publish --tag=loglytics-migrations
```

## Quick Start

Navigate to `/log-viewer` in your browser. Done!

## Configuration

### Route & Middleware

```php
// config/loglytics.php
'route' => [
    'prefix' => 'log-viewer',        // Change URL prefix
    'middleware' => ['web', 'auth'],  // Add your middleware
    'domain' => null,                 // e.g. 'logs.example.com'
],
```

### Authorization

Protect the log viewer with a Gate (evaluated via middleware after `web`/`auth` middleware):

```php
// app/Providers/AuthServiceProvider.php (or AppServiceProvider in Laravel 11)
public function boot(): void
{
    Gate::define('viewLogViewer', function ($user) {
        return $user->isAdmin();
    });
}
```

```php
// config/loglytics.php
'authorization' => [
    'enabled' => true,
    'gate' => 'viewLogViewer',
    'redirect_to' => null, // null = HTTP 403, or set e.g. '/' to redirect web requests
],
```

Or use an allow-list (supports integer IDs or UUID strings):

```php
'authorization' => [
    'enabled' => true,
    'allow_only' => [1, 2, 3], // User IDs or UUIDs
],
```

> When `authorization.enabled` is `true` and neither `gate` nor `allow_only` grants access, requests fail closed with HTTP 403 (or redirect if `redirect_to` is set).

### UUID Support

If your `users` table uses UUIDs:

```php
'database' => [
    'user_model' => \App\Models\User::class,
    'user_primary_key_type' => 'uuid',
],
```

### Custom Log Path

```php
'log_path' => '/var/log/my-app', // Absolute path
```

### Caching

```php
'cache' => [
    'enabled' => true,
    'prefix' => 'loglytics',
    'ttl' => 60, // seconds
    'store' => null, // null = default store, or a dedicated store (e.g. 'redis')
],
```

## Production Setup

```php
// config/loglytics.php
return [
    'route' => [
        'prefix' => 'admin/logs',
        'middleware' => ['web', 'auth'],
    ],
    'authorization' => [
        'enabled' => true,
        'gate' => 'viewLogViewer',
    ],
    'cache' => [
        'enabled' => true,
        'ttl' => 120,
    ],
];
```

## Package Structure

```
fqathf/loglytics/
├── config/loglytics.php
├── database/migrations/
├── resources/views/
├── routes/web.php
├── src/
│   ├── Http/
│   │   ├── Controllers/LogViewerController.php
│   │   └── Middleware/AuthorizeLoglytics.php
│   ├── Models/LogBugStatus.php
│   ├── Services/LogViewerService.php
│   └── LogViewerServiceProvider.php
├── CHANGELOG.md
├── CONTRIBUTING.md
└── README.md
```

## Security

If you discover a security vulnerability, please report it through [GitHub Security Advisories](https://github.com/fqathf/loglytics/security/advisories/new) instead of using the issue tracker.

## License

MIT License. See [LICENSE](LICENSE) for details.
