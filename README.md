# Loglytics

A lightweight and powerful **Crashlytics-like** log viewer package for Laravel. Parse, track, and manage your Laravel application logs with a beautiful standalone UI.

## Features

- **Crashlytics-style Error Grouping** - Errors are automatically grouped by exception type
- **Bug Status Tracking** - Mark individual log occurrences as `solved` or `open`
- **Bulk Status Updates** - Select and update multiple log entries at once
- **Date Range Filtering** - Filter logs by preset ranges (1 day, 3 days, 1 week, etc.) or custom dates
- **Severity & Trend Analysis** - Visual indicators for severity levels and trend direction
- **User Context** - Automatically resolves user information from log entries
- **Stack Trace Viewer** - Full stack trace display with syntax highlighting
- **Log Archive** - Archive `laravel.log` with one click
- **Download Logs** - Download any log file directly
- **Standalone UI** - No conflicts with your existing admin panel (Bootstrap 5 + Feather Icons via CDN)
- **Configurable** - Customize route prefix, middleware, log path, and more

## Requirements

- PHP ^8.0
- Laravel ^9.0 | ^10.0 | ^11.0
- SQLite or MySQL/PostgreSQL database (for bug status tracking)

## Installation

```bash
composer require fqathf/loglytics
```

The service provider is auto-discovered. Publish the config and run migrations:

```bash
# Publish config file
php artisan vendor:publish --tag=loglytics-config

# Run migrations (creates log_bug_statuses table)
php artisan migrate

# Optional: Publish views to customize
php artisan vendor:publish --tag=loglytics-views
```

## Configuration

After publishing, edit `config/loglytics.php`:

```php
return [
    'route' => [
        'prefix' => 'log-viewer',       // URL prefix
        'middleware' => ['web', 'auth'], // Route middleware
    ],

    'database' => [
        'user_model' => \App\Models\User::class, // Your User model
        'user_primary_key_type' => 'bigInteger',  // 'bigInteger', 'uuid', or 'integer'
        'table_name' => 'log_bug_statuses',
    ],

    'max_file_size' => 20971520, // 20 MB
    'max_entries' => 2000,       // Max log entries per parse
];
```

## Usage

Navigate to `/log-viewer` in your browser. That's it!

### Customizing the URL

```php
// config/loglytics.php
'route' => [
    'prefix' => 'admin/logs',
    'middleware' => ['web', 'auth', 'admin'],
],
```

### Using UUID for Users

If your `users` table uses UUIDs:

```php
'database' => [
    'user_model' => \App\Models\User::class,
    'user_primary_key_type' => 'uuid',
],
```

## Package Structure

```
fqathf/loglytics/
├── config/
│   └── loglytics.php
├── database/
│   └── migrations/
│       └── create_log_bug_statuses_table.php
├── resources/
│   └── views/
│       ├── layout.blade.php
│       ├── index.blade.php
│       ├── detail.blade.php
│       └── show.blade.php
├── routes/
│   └── web.php
├── src/
│   ├── Http/Controllers/
│   │   └── LogViewerController.php
│   ├── Models/
│   │   └── LogBugStatus.php
│   ├── Services/
│   │   └── LogViewerService.php
│   └── LogViewerServiceProvider.php
└── composer.json
```

## License

MIT License. See [LICENSE](LICENSE) for details.
