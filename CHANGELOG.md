# Changelog

All notable changes to `fqathf/loglytics` will be documented in this file.

## [1.0.0] - 2026-07-10

> **Note:** Laravel 9 and PHP 8.0 support dropped due to security advisories blocking `laravel/framework ^9.0` via Composer, and `symfony/http-foundation` (transitive dependency) requiring PHP ^8.1.

### Added
- Crashlytics-style error grouping by exception type
- Bug status tracking (open/solved) with bulk actions
- Date range filtering (preset & custom)
- Level filtering (ERROR, WARNING, INFO, DEBUG)
- Severity & trend analysis with visual indicators
- User context resolution from log entries
- Stack trace viewer
- Log archive & download
- CSV export for filtered results
- Dark mode toggle (persisted in localStorage)
- Configurable authorization gate
- Configurable rate limiting on write endpoints
- Log parsing cache for better performance
- Standalone UI (Bootstrap 5 + Feather Icons via CDN)
- Publishable config, views, and migrations
- Support for Laravel 10 and 11
- Configurable User model with UUID/integer/bigInteger support

### Security
- Path traversal prevention via `basename()` sanitization
- Rate limiting on write operations (archive, toggle status)
- CDN Subresource Integrity (SRI) for all external scripts
- `noindex, nofollow` meta tag to prevent indexing
- Max bulk operations capped at 100 items per request
- Input length validation on all user-supplied fields
