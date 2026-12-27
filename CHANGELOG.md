# Changelog

All notable changes to `fqathf/loglytics` will be documented in this file.

## [Unreleased]

### Added
- Dedicated `AuthorizeLoglytics` middleware with fail-closed behavior and optional `redirect_to` support
- Dashboard PSR-3 level filter pills (`CRITICAL`, `ERROR`, `WARNING`, `INFO`, `DEBUG`, plus active `EMERGENCY`/`ALERT`/`NOTICE`)
- Full filter propagation (`start_date`, `end_date`, `range_preset`, `level`) from dashboard to detail view, DataTables, and CSV export
- Batched `LogViewerService::bulkToggleBugStatus()` using transactional `upsert` (up to 500 entries per request)
- Direct "Mark as Solved / Reopen" status toggle on the standalone log entry view (`show.blade.php`)
- "Copy Raw" and "Full Page" actions in the log detail modal, plus Escape/click-outside dismissal
- Live dark/light Chart.js theme updates, flash-free initial theme detection, and dark-mode styling for SweetAlert2 & Flatpickr
- Database indexes on `status` and `solved_by` in the `log_bug_statuses` migration
- PHPStan static analysis job (level 6) in GitHub Actions CI

### Changed
- **Minimum requirements**: Raised package requirements to PHP `^8.2` and Laravel `^12.0 | ^13.0` (Laravel 13 requires PHP `^8.3`), dropping EOL PHP 8.1 and Laravel 10/11
- **Dev tooling**: Upgraded to Larastan `^3.0` (PHPStan 2), Orchestra Testbench `^10.0 | ^11.0`, and PHPUnit `^11.5.3 | ^12.0 | ^13.0`
- **CI security**: Updated GitHub Actions matrix to PHP `8.2`–`8.5` & Laravel `12.*`/`13.*` (analyse job on PHP `8.4`), removed `policy.advisories.block false`, and added `composer audit --no-interaction`

### Fixed
- **Authorization lifecycle**: Moved authorization out of `LogViewerController::__construct()` into middleware so session authentication, `php artisan route:list`, and `php artisan route:cache` work properly
- **UUID user support**: Updated `toggleBugStatus`, `bulkToggleBugStatus`, `resolveUserName`, and JSON context parsing to support both integer and UUID string user IDs without `TypeError` or `(int)` corruption
- **Cache invalidation**: Added version-based invalidation and file fingerprint (`filemtime` + `filesize`) honoring `loglytics.cache.store` across all cache drivers without flushing unrelated app cache
- **Log parser accuracy**:
  - Support Monolog 3 / Laravel 11 ISO-8601 timestamps with microseconds/timezones and hyphenated environment names
  - Support SQLSTATE & negative exception codes (e.g. `42S02`, `HY000`, `-1`) so `QueryException`/`PDOException` are no longer misclassified as `Unknown`
  - Parse Laravel's default `{"userId":...,"exception":...}` context format and JSON-escaped `\n` stacktraces
  - Retain the newest `max_entries` entries (instead of stopping at the oldest entries) using an O(1) circular buffer
  - Eliminate duplicate first-line message in `raw` log output and normalize Windows CRLF (`\r\n`) in sampled chunks
- **Performance**: Scoped `LogBugStatus` loading with `whereIn`, batch-loaded user names in a single query (fixing N+1 & Octane static cache leak), and eliminated double log parsing on dashboard load
- **Crash-free rate math**: Count only crash-level events (`EMERGENCY`, `ALERT`, `CRITICAL`, `ERROR`) instead of treating `INFO`/`DEBUG` logs as crashes, and align badge & chart values
- **Security & JS safety**:
  - Added CSV formula-injection neutralization (CWE-1236) and UTF-8 BOM to CSV exports
  - Replaced raw Blade string interpolation in JavaScript with `@json(...)` (fixing backslash syntax errors on PHP exception namespaces like `Illuminate\...` and preventing XSS)
  - Gracefully ignore invalid `start_date`/`end_date` query params instead of throwing HTTP 500
- **PHPUnit 10/11 compatibility**: Removed deprecated `verbose` and `<coverage>` config attributes in `phpunit.xml`
- Moved `mergeConfigFrom()` into `LogViewerServiceProvider::register()` per Laravel package conventions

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
- Standalone UI with pure CSS and Feather Icons
- Publishable config, views, and migrations
- Support for Laravel 10 and 11
- Configurable User model with UUID/integer/bigInteger support

### Security
- Path traversal prevention via `basename()` sanitization
- Rate limiting on write operations (archive, toggle status)
- `noindex, nofollow` meta tag to prevent indexing
- Input length validation on all user-supplied fields
