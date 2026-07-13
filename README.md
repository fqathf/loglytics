# Loglytics

<!-- placeholder, update setelah publish ke packagist -->
[![Latest Stable Version](https://img.shields.io/packagist/v/fqathf/loglytics?label=stable&style=flat-square)](https://packagist.org/packages/fqathf/loglytics)
[![Build Status](https://img.shields.io/github/actions/workflow/status/fqathf/loglytics/tests.yml?branch=master&label=tests&style=flat-square)](https://github.com/fqathf/loglytics/actions/workflows/tests.yml)
[![License](https://img.shields.io/github/license/fqathf/loglytics?style=flat-square)](https://github.com/fqathf/loglytics/blob/master/LICENSE)
[![PHP Version](https://img.shields.io/packagist/php-v/fqathf/loglytics?style=flat-square)](https://packagist.org/packages/fqathf/loglytics)

A lightweight and powerful **Crashlytics-like** log viewer package for Laravel. Parse, track, and manage your Laravel application logs with a beautiful standalone UI.

## Features

- **Crashlytics-style Error Grouping** — Errors automatically grouped by exception type
- **Bug Status Tracking** — Mark occurrences as `solved` or `open`
- **Bulk Status Updates** — Select and update multiple entries at once
- **Level Filtering** — Filter by ERROR, WARNING, INFO, DEBUG
- **Date Range Filtering** — Preset ranges (1 day, 1 week, etc.) or custom dates
- **Severity & Trend Analysis** — Visual indicators for severity and trend direction
- **CSV Export** — Export filtered log data to CSV
- **Dark Mode** — Toggle between light and dark themes
- **Log Caching** — Parsed results cached for better performance
- **Standalone UI** — Bootstrap 5 + Feather Icons via CDN, no conflicts with your admin panel
- **Configurable Authorization** — Gate-based or allow-list authorization
- **Rate Limiting** — Built-in rate limiting on write operations
- **Supports Laravel 9, 10, 11**

## Requirements

- **PHP** ^8.1
- **Laravel** ^10.0 | ^11.0
- **SQLite or MySQL/PostgreSQL** (for bug status tracking)

## Installation

```bash
composer require fqathf/loglytics
```

The service provider is auto-discovered. Run migrations:

```bash
php artisan migrate
```

### Optional: Publish Configuration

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

Protect the log viewer with a Gate:

```php
// app/Providers/AuthServiceProvider.php
public function boot()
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
],
```

Or use an allow-list:

```php
'authorization' => [
    'enabled' => true,
    'allow_only' => [1, 2, 3], // User IDs
],
```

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
],
```

## Integration Guide

### Minimal Setup

```bash
composer require fqathf/loglytics
php artisan migrate
# Visit /log-viewer
```

### Production Setup

```php
// config/loglytics.php
return [
    'route' => [
        'prefix' => 'admin/logs',
        'middleware' => ['web', 'auth', 'admin'],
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

### Customizing Views

```bash
php artisan vendor:publish --tag=loglytics-views
# Edit resources/views/vendor/loglytics/*.blade.php
```

## Package Structure

```
fqathf/loglytics/
├── config/loglytics.php
├── database/migrations/
├── resources/views/
├── routes/web.php
├── src/
│   ├── Http/Controllers/LogViewerController.php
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
