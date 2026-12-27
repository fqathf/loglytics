# Security Policy

## Supported Versions

| Version | Supported          |
|---------|--------------------|
| 1.0.x   | :white_check_mark: |
| < 1.0   | :x:                |

**Requirements:** PHP ^8.2 (PHP ^8.3 for Laravel 13), Laravel ^12.0 | ^13.0

## Reporting a Vulnerability

If you discover a security vulnerability within Loglytics, please report it through [GitHub Security Advisories](https://github.com/fqathf/loglytics/security/advisories/new). **Do not open a public issue.**

We will respond within 48 hours and work with you to understand and address the issue.

## Security Best Practices for Users

When using Loglytics in production:

1. **Always use authentication** — Enable `loglytics.authorization.enabled` in your config
2. **Restrict access** — Use `allow_only` or define a Gate in your `AuthServiceProvider`
3. **Use HTTPS** — Serve your application over HTTPS
4. **Keep updated** — Always use the latest version of Loglytics
5. **Review logs** — Regularly review who has accessed the log viewer

## Configuration Example

```php
// config/loglytics.php
'authorization' => [
    'enabled' => true,
    'gate' => 'viewLogViewer', // Define this gate in AuthServiceProvider
],
```

```php
// app/Providers/AuthServiceProvider.php
Gate::define('viewLogViewer', function ($user) {
    return $user->isAdmin(); // Your custom logic
});
```
