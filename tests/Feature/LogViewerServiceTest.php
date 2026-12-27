<?php

namespace Fqathf\Loglytics\Tests\Feature;

use Fqathf\Loglytics\Models\LogBugStatus;
use Fqathf\Loglytics\Services\LogViewerService;
use Fqathf\Loglytics\Tests\TestCase;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class LogViewerServiceTest extends TestCase
{
    protected LogViewerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LogViewerService();
    }

    // ─── Parsing ─────────────────────────────────────────────────────────────

    public function test_parses_standard_laravel_log_entries(): void
    {
        $logContent = <<<'LOG'
[2026-07-10 10:30:00] local.ERROR: Test exception message {"exception":"[object] (InvalidArgumentException(code: 0): Test exception message at /var/www/app/Http/Controllers/TestController.php:42)"}
[2026-07-10 10:31:00] local.WARNING: Deprecated function called {"exception":"[object] (ErrorException(code: 0): Deprecated function called at /var/www/app/Services/TestService.php:15)"}
[2026-07-10 10:32:00] local.INFO: User logged in successfully
[2026-07-10 10:33:00] local.DEBUG: Debug message for testing
LOG;

        $filename = 'loglytics-test-parse-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $result = $this->service->parseLogFile($filename);

        $this->assertEquals(4, $result['total']);
        $this->assertArrayHasKey('errors', $result);
        $this->assertArrayHasKey('summary', $result);

        $errors = $result['errors'];
        $this->assertTrue($errors->has('InvalidArgumentException'));
        $this->assertTrue($errors->has('ErrorException'));

        $unknownEntries = $errors->get('Unknown', collect());
        $this->assertCount(2, $unknownEntries);

        $errorEntry = $errors->get('InvalidArgumentException')->first();
        $this->assertEquals('2026-07-10 10:30:00', $errorEntry['datetime']);
        $this->assertEquals('ERROR', $errorEntry['level']);
        $this->assertEquals('InvalidArgumentException', $errorEntry['exception_type']);
        $this->assertEquals('Test exception message', $errorEntry['message']);
        $this->assertNotNull($errorEntry['hash']);

        // Raw log should not duplicate the first line
        $this->assertSame(1, substr_count($errorEntry['raw'], 'Test exception message {"exception"'));

        $summary = $result['summary'];
        $this->assertGreaterThanOrEqual(1, $summary->count());
        $this->assertArrayHasKey('exception_short', $summary->first());
        $this->assertArrayHasKey('count', $summary->first());
        $this->assertArrayHasKey('severity', $summary->first());
    }

    public function test_parses_sqlstate_alphanumeric_codes_and_negative_codes(): void
    {
        $logContent = <<<'LOG'
[2026-07-10 11:00:00] production.ERROR: SQLSTATE[42S02]: Base table not found {"exception":"[object] (Illuminate\\Database\\QueryException(code: 42S02): SQLSTATE[42S02]: Base table not found at /var/www/vendor/laravel/Connection.php:760)"}
[2026-07-10 11:01:00] production.ERROR: Custom negative code {"exception":"[object] (RuntimeException(code: -1): Custom negative code at /var/www/app/Foo.php:12)"}
LOG;

        $filename = 'loglytics-test-sqlstate-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $result = $this->service->parseLogFile($filename);

        $this->assertTrue($result['errors']->has('Illuminate\Database\QueryException'));
        $queryEntry = $result['errors']->get('Illuminate\Database\QueryException')->first();
        $this->assertSame('42S02', $queryEntry['exception_code']);
        $this->assertSame('/var/www/vendor/laravel/Connection.php', $queryEntry['file']);
        $this->assertSame(760, $queryEntry['line']);

        $this->assertTrue($result['errors']->has('RuntimeException'));
        $runtimeEntry = $result['errors']->get('RuntimeException')->first();
        $this->assertSame('-1', $runtimeEntry['exception_code']);
    }

    public function test_parses_laravel_default_userid_context_and_escaped_stacktrace(): void
    {
        $user = $this->createTestUser();

        $payload = json_encode([
            'userId' => $user->id,
            'exception' => "[object] (DomainException(code: 0): Order rejected at /var/www/app/Orders.php:99)\n[stacktrace]\n#0 /var/www/app/Orders.php(99): handle()\n#1 /var/www/app/Kernel.php(45): dispatch()",
        ], JSON_UNESCAPED_SLASHES);

        $logContent = "[2026-07-10T11:30:00.123456+00:00] pre-prod.ERROR: Order rejected {$payload}\r\n";

        $filename = 'loglytics-test-userid-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $result = $this->service->parseLogFile($filename);
        $this->assertSame(1, $result['total']);
        $this->assertTrue($result['errors']->has('DomainException'));

        $entry = $result['errors']->get('DomainException')->first();
        $this->assertSame('pre-prod', $entry['environment']);
        $this->assertSame('2026-07-10 11:30:00', $entry['datetime']);
        $this->assertSame('Order rejected', $entry['message']);
        $this->assertSame($user->id, $entry['user_id']);
        $this->assertSame($user->name, $entry['user_name']);
        $this->assertCount(2, $entry['stacktrace']);
        $this->assertStringContainsString('Orders.php', $entry['stacktrace'][0]['trace']);
    }

    public function test_stream_parser_retains_newest_max_entries_instead_of_oldest(): void
    {
        $originalMax = config('loglytics.max_entries');
        config(['loglytics.max_entries' => 3]);

        $lines = [];
        for ($i = 1; $i <= 8; $i++) {
            $sec = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $lines[] = "[2026-07-10 10:00:{$sec}] local.ERROR: Entry #{$i}";
        }
        $filename = 'loglytics-test-tail-' . uniqid() . '.log';
        $this->createFakeLog($filename, implode("\n", $lines) . "\n");

        try {
            $result = $this->service->parseLogFile($filename);
            $this->assertSame(3, $result['total']);

            $messages = $result['errors']->flatten(1)->pluck('message')->all();
            $this->assertSame(['Entry #6', 'Entry #7', 'Entry #8'], $messages);
        } finally {
            config(['loglytics.max_entries' => $originalMax]);
        }
    }

    public function test_parses_multiline_stacktrace_entries(): void
    {
        $logContent = <<<'LOG'
[2026-07-10 11:00:00] local.ERROR: SQLSTATE[HY000]: General error {"exception":"[object] (Illuminate\Database\QueryException(code: 0): SQLSTATE[HY000]: General error at /var/www/vendor/laravel/framework/src/Illuminate/Database/Connection.php:421)"}
Stack trace:
#0 /var/www/vendor/laravel/framework/src/Illuminate/Database/Connection.php(421): Illuminate\Database\Connection->run()
#1 /var/www/vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php(2623): Illuminate\Database\Connection->select()
LOG;

        $filename = 'loglytics-test-stacktrace-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $result = $this->service->parseLogFile($filename);
        $this->assertEquals(1, $result['total']);

        $entry = $result['errors']->first()->first();
        $this->assertCount(2, $entry['stacktrace']);
        $this->assertEquals(0, $entry['stacktrace'][0]['index']);
        $this->assertEquals(1, $entry['stacktrace'][1]['index']);
        $this->assertStringContainsString('Connection.php', $entry['stacktrace'][0]['trace']);
    }

    public function test_filters_entries_by_date_range(): void
    {
        $logContent = <<<'LOG'
[2026-07-01 10:00:00] local.ERROR: Old error
[2026-07-10 10:00:00] local.ERROR: Recent error
[2026-07-15 10:00:00] local.ERROR: Future error
LOG;

        $filename = 'loglytics-test-daterange-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $result = $this->service->parseLogFile($filename, '2026-07-05', '2026-07-12');
        $this->assertEquals(1, $result['total']);

        $entry = $result['errors']->first()->first();
        $this->assertEquals('Recent error', $entry['message']);
    }

    public function test_filters_entries_by_level(): void
    {
        $logContent = <<<'LOG'
[2026-07-10 10:00:00] local.ERROR: Error message
[2026-07-10 10:01:00] local.WARNING: Warning message
[2026-07-10 10:02:00] local.INFO: Info message
LOG;

        $filename = 'loglytics-test-level-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $result = $this->service->parseLogFile($filename, null, null, 'ERROR');
        $this->assertEquals(1, $result['total']);

        $entry = $result['errors']->first()->first();
        $this->assertEquals('ERROR', $entry['level']);
    }

    // ─── Caching & Invalidation ──────────────────────────────────────────────

    public function test_cache_invalidates_on_status_toggle_without_flushing_app_cache(): void
    {
        config(['loglytics.cache.enabled' => true]);
        config(['loglytics.cache.ttl' => 300]);

        $filename = 'loglytics-test-cache-' . uniqid() . '.log';
        $this->createFakeLog($filename, "[2026-07-10 10:00:00] local.ERROR: Cached error\n");

        Cache::put('host_app_unrelated_key', 'still-here', 300);

        $before = $this->service->parseLogFile($filename);
        $entry = $before['errors']->first()->first();
        $this->assertSame('open', $entry['bug_status']);

        $this->service->toggleBugStatus($entry['hash'], 'solved', null, 'Resolved');

        // Must reflect updated status immediately even with cache enabled
        $after = $this->service->parseLogFile($filename);
        $updatedEntry = $after['errors']->first()->first();
        $this->assertSame('solved', $updatedEntry['bug_status']);
        $this->assertSame('Resolved', $updatedEntry['bug_notes']);

        // Unrelated host app cache key must remain untouched
        $this->assertSame('still-here', Cache::get('host_app_unrelated_key'));
    }

    public function test_cache_invalidates_when_log_file_changes_on_disk(): void
    {
        config(['loglytics.cache.enabled' => true]);
        config(['loglytics.cache.ttl' => 300]);

        $filename = 'loglytics-test-mtime-' . uniqid() . '.log';
        $path = $this->createFakeLog($filename, "[2026-07-10 10:00:00] local.ERROR: First entry\n");

        $first = $this->service->parseLogFile($filename);
        $this->assertSame(1, $first['total']);

        file_put_contents($path, "[2026-07-10 10:00:00] local.ERROR: First entry\n[2026-07-10 10:01:00] local.ERROR: Second entry\n");

        $second = $this->service->parseLogFile($filename);
        $this->assertSame(2, $second['total']);
    }

    // ─── Directory Traversal ─────────────────────────────────────────────────

    public function test_traversal_with_double_dots_resolves_to_basename_only(): void
    {
        $result = $this->service->getLogFilePath('../../etc/passwd');
        $this->assertNull($result);
    }

    public function test_traversal_with_encoded_slash_resolves_to_basename_only(): void
    {
        $result = $this->service->getLogFilePath('../../../etc/shadow');
        $this->assertNull($result);
    }

    public function test_basename_strips_directory_traversal_components(): void
    {
        $logContent = "[2026-07-10 10:00:00] local.ERROR: Test\n";
        $filename = 'loglytics-test-basename-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $result = $this->service->getLogFilePath('../../' . $filename);
        $this->assertNotNull($result);
        $this->assertStringContainsString($filename, $result);
    }

    public function test_throws_exception_on_empty_filename(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid log filename');
        $this->service->getLogFilePath('');
    }

    public function test_throws_exception_on_dot_dot_filename(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid log filename');
        $this->service->getLogFilePath('..');
    }

    public function test_resolves_valid_filename_safely(): void
    {
        $logContent = "[2026-07-10 10:00:00] local.ERROR: Test\n";
        $filename = 'loglytics-test-safe-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $result = $this->service->getLogFilePath($filename);
        $this->assertNotNull($result);
        $this->assertStringContainsString($filename, $result);
    }

    public function test_get_log_files_returns_collection(): void
    {
        $result = $this->service->getLogFiles();
        $this->assertInstanceOf(\Illuminate\Support\Collection::class, $result);

        foreach ($result as $file) {
            $this->assertArrayHasKey('name', $file);
            $this->assertArrayHasKey('size', $file);
            $this->assertArrayHasKey('modified', $file);
        }
    }

    // ─── Model & UUID Integration ────────────────────────────────────────────

    public function test_toggle_bug_status_creates_new_record(): void
    {
        $hash = hash('sha256', '2026-07-10 10:00:00InvalidArgumentExceptionTest');
        $exceptionType = 'InvalidArgumentException';

        $bugStatus = $this->service->toggleBugStatus($hash, 'solved', null, 'Fixed in v1.0.1', $exceptionType);

        $this->assertNotNull($bugStatus->id);
        $this->assertEquals($hash, $bugStatus->log_hash);
        $this->assertEquals('solved', $bugStatus->status);
        $this->assertEquals($exceptionType, $bugStatus->exception_type);
        $this->assertEquals('Fixed in v1.0.1', $bugStatus->notes);
        $this->assertNotNull($bugStatus->solved_at);

        $bugStatus->delete();
    }

    public function test_toggle_and_bulk_toggle_accept_uuid_user_ids(): void
    {
        $uuid = '550e8400-e29b-41d4-a716-446655440000';
        $hash1 = hash('sha256', 'uuid-test-1');
        $hash2 = hash('sha256', 'uuid-test-2');

        $single = $this->service->toggleBugStatus($hash1, 'solved', $uuid, 'UUID solver', 'RuntimeException');
        $this->assertSame($uuid, (string) $single->solved_by);

        $count = $this->service->bulkToggleBugStatus([$hash1, $hash2], 'solved', $uuid, 'UUID bulk', 'RuntimeException');
        $this->assertSame(2, $count);
        $this->assertSame(2, LogBugStatus::whereIn('log_hash', [$hash1, $hash2])->where('solved_by', $uuid)->count());
    }

    public function test_toggle_bug_status_updates_existing_record(): void
    {
        $hash = hash('sha256', '2026-07-10 10:00:00ExceptionUpdate');
        $exceptionType = 'RuntimeException';

        $first = $this->service->toggleBugStatus($hash, 'solved', null, 'First note', $exceptionType);
        $firstId = $first->id;

        $second = $this->service->toggleBugStatus($hash, 'open', null, 'Reopened', $exceptionType);

        $this->assertEquals($firstId, $second->id);
        $this->assertEquals('open', $second->status);
        $this->assertEquals('Reopened', $second->notes);
        $this->assertNull($second->solved_at);

        $second->delete();
    }

    public function test_toggle_bug_status_with_bulk_operations(): void
    {
        $hashes = [];
        for ($i = 0; $i < 3; $i++) {
            $hashes[] = hash('sha256', "2026-07-10 10:00:{$i}BulkTest{$i}");
        }

        $this->service->bulkToggleBugStatus($hashes, 'open', null, null, 'BulkTest');
        $updated = $this->service->bulkToggleBugStatus($hashes, 'solved', null, 'Bulk solved', 'BulkTest');

        $this->assertSame(3, $updated);
        $statuses = LogBugStatus::whereIn('log_hash', $hashes)->get();
        $this->assertCount(3, $statuses);
        $this->assertEquals(3, $statuses->where('status', 'solved')->count());

        LogBugStatus::whereIn('log_hash', $hashes)->delete();
    }

    // ─── Statistics & Crash-free Rate ────────────────────────────────────────

    public function test_statistics_returns_expected_keys(): void
    {
        $logContent = <<<'LOG'
[2026-07-10 10:00:00] local.ERROR: Test error 1
[2026-07-10 10:01:00] local.ERROR: Test error 2
[2026-07-10 10:02:00] local.WARNING: Test warning
LOG;

        $filename = 'loglytics-test-stats-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $stats = $this->service->getStatistics($filename);

        $this->assertArrayHasKey('total_errors', $stats);
        $this->assertArrayHasKey('unique_exceptions', $stats);
        $this->assertArrayHasKey('bugs_solved', $stats);
        $this->assertArrayHasKey('bugs_open', $stats);
        $this->assertArrayHasKey('crash_free_rate', $stats);
        $this->assertArrayHasKey('chart', $stats);
        $this->assertArrayHasKey('trend_labels', $stats['chart']);
        $this->assertArrayHasKey('trend_datasets', $stats['chart']);

        $this->assertEquals(3, $stats['total_errors']);
        $this->assertEquals(3, $stats['bugs_open']);
        // 2 ERROR entries on 1 day => 100 - (2 * 2) = 96.0% (WARNING is not counted as crash)
        $this->assertEquals(96.0, $stats['crash_free_rate']);
    }

    public function test_info_and_debug_logs_report_100_percent_crash_free_rate(): void
    {
        $logContent = <<<'LOG'
[2026-07-10 10:00:00] local.INFO: User signed in
[2026-07-10 10:01:00] local.DEBUG: Cache hit
[2026-07-10 10:02:00] local.WARNING: Slow query
LOG;

        $filename = 'loglytics-test-info-only-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $stats = $this->service->getStatistics($filename);

        $this->assertEquals(100.0, $stats['crash_free_rate']);
        $this->assertEquals([100], $stats['chart']['crash_free_data']->all());
    }

    public function test_bounded_date_range_fills_missing_days_in_chart_labels(): void
    {
        $logContent = "[2026-07-10 10:00:00] local.ERROR: Single day error\n";
        $filename = 'loglytics-test-range-fill-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        $stats = $this->service->getStatistics($filename, '2026-07-09', '2026-07-11');

        $this->assertSame(['2026-07-09', '2026-07-10', '2026-07-11'], $stats['chart']['trend_labels']->all());
        $this->assertSame([100, 98, 100], $stats['chart']['crash_free_data']->all());
        $this->assertEquals(99.3, $stats['crash_free_rate']);
    }

    // ─── Sampling Robustness ─────────────────────────────────────────────────

    public function test_sampling_handles_small_max_file_size_without_errors(): void
    {
        $originalMaxSize = config('loglytics.max_file_size');
        config(['loglytics.max_file_size' => 100]);

        $logContent = <<<'LOG'
[2026-07-10 10:00:00] local.ERROR: First error {"exception":"[object] (InvalidArgumentException(code: 0): First error at /app/Test.php:10)"}
[2026-07-10 10:01:00] local.WARNING: Second warning {"exception":"[object] (ErrorException(code: 0): Second warning at /app/Test.php:20)"}
[2026-07-10 10:02:00] local.INFO: Third info message
LOG;

        $filename = 'loglytics-test-sampling-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        try {
            $result = $this->service->parseLogFile($filename);

            $this->assertIsArray($result);
            $this->assertArrayHasKey('errors', $result);
            $this->assertArrayHasKey('summary', $result);
            $this->assertArrayHasKey('total', $result);

            $this->assertGreaterThanOrEqual(1, $result['total'], 'Should parse at least one entry via sampling');

            $allEntries = $result['errors']->flatten(1);
            $this->assertGreaterThanOrEqual(1, $allEntries->count());

            foreach ($allEntries as $entry) {
                $this->assertArrayHasKey('datetime', $entry);
                $this->assertArrayHasKey('level', $entry);
                $this->assertArrayHasKey('message', $entry);
                $this->assertArrayHasKey('hash', $entry);
                $this->assertNotEmpty($entry['hash'], 'Hash must not be empty');
                $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $entry['datetime']);
                $this->assertMatchesRegularExpression('/^(EMERGENCY|ALERT|CRITICAL|ERROR|WARNING|NOTICE|INFO|DEBUG)$/', $entry['level']);
            }
        } finally {
            config(['loglytics.max_file_size' => $originalMaxSize]);
        }
    }

    public function test_sampling_handles_file_exactly_at_boundary(): void
    {
        $originalMaxSize = config('loglytics.max_file_size');
        config(['loglytics.max_file_size' => 200]);

        $logContent = <<<'LOG'
[2026-07-10 10:00:00] local.ERROR: Boundary test error
[2026-07-10 10:01:00] local.WARNING: Boundary test warning
LOG;

        $filename = 'loglytics-test-boundary-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        try {
            $result = $this->service->parseLogFile($filename);

            $this->assertGreaterThanOrEqual(1, $result['total']);
            $this->assertNotEmpty($result['summary']);
        } finally {
            config(['loglytics.max_file_size' => $originalMaxSize]);
        }
    }

    public function test_sampling_handles_empty_file(): void
    {
        $originalMaxSize = config('loglytics.max_file_size');
        config(['loglytics.max_file_size' => 1]);

        $filename = 'loglytics-test-empty-' . uniqid() . '.log';
        $this->createFakeLog($filename, '');

        try {
            $result = $this->service->parseLogFile($filename);

            $this->assertEquals(0, $result['total']);
            $this->assertCount(0, $result['errors']);
            $this->assertCount(0, $result['summary']);
        } finally {
            config(['loglytics.max_file_size' => $originalMaxSize]);
        }
    }

    public function test_sampling_handles_file_with_partial_last_line(): void
    {
        $originalMaxSize = config('loglytics.max_file_size');
        config(['loglytics.max_file_size' => 50]);

        $lines = [];
        for ($i = 0; $i < 10; $i++) {
            $lines[] = "[2026-07-10 10:0{$i}:00] local.ERROR: Error number {$i} in sequence";
        }
        $logContent = implode("\r\n", $lines) . "\r\n";

        $filename = 'loglytics-test-partial-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        try {
            $result = $this->service->parseLogFile($filename);

            $this->assertIsArray($result);
            $this->assertGreaterThanOrEqual(1, $result['total'], 'Should parse entries even with partial line splits');

            $allEntries = $result['errors']->flatten(1);
            foreach ($allEntries as $entry) {
                $this->assertNotEmpty($entry['datetime'], 'datetime must not be empty (corrupted line?)');
                $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $entry['datetime']);
            }
        } finally {
            config(['loglytics.max_file_size' => $originalMaxSize]);
        }
    }

    public function test_sampling_does_not_exceed_max_entries(): void
    {
        $originalMaxSize = config('loglytics.max_file_size');
        $originalMaxEntries = config('loglytics.max_entries');
        config(['loglytics.max_file_size' => 10]);
        config(['loglytics.max_entries' => 5]);

        $lines = [];
        for ($i = 0; $i < 20; $i++) {
            $lines[] = '[2026-07-10 10:0' . ($i % 10) . ':' . str_pad((string) $i, 2, '0', STR_PAD_LEFT) . "] local.ERROR: Entry {$i}";
        }
        $logContent = implode("\n", $lines) . "\n";

        $filename = 'loglytics-test-maxentries-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        try {
            $result = $this->service->parseLogFile($filename);

            $this->assertLessThanOrEqual(5, $result['total'], 'Must not exceed max_entries limit');
        } finally {
            config(['loglytics.max_file_size' => $originalMaxSize]);
            config(['loglytics.max_entries' => $originalMaxEntries]);
        }
    }

    public function test_sampling_preserves_exception_type_grouping(): void
    {
        $originalMaxSize = config('loglytics.max_file_size');
        config(['loglytics.max_file_size' => 80]);

        $logContent = <<<'LOG'
[2026-07-10 10:00:00] local.ERROR: Validation failed {"exception":"[object] (Illuminate\Validation\ValidationException(code: 0): Validation failed at /app/Http/Controllers/UserController.php:55)"}
[2026-07-10 10:01:00] local.ERROR: Validation failed again {"exception":"[object] (Illuminate\Validation\ValidationException(code: 0): Validation failed again at /app/Http/Controllers/UserController.php:60)"}
[2026-07-10 10:02:00] local.ERROR: Connection lost {"exception":"[object] (Illuminate\Database\QueryException(code: 0): Connection lost at /app/Database/Connection.php:30)"}
LOG;

        $filename = 'loglytics-test-grouping-' . uniqid() . '.log';
        $this->createFakeLog($filename, $logContent);

        try {
            $result = $this->service->parseLogFile($filename);

            $errors = $result['errors'];
            $this->assertTrue($errors->has('Illuminate\Validation\ValidationException'), 'Should group ValidationException entries');
            $this->assertTrue($errors->has('Illuminate\Database\QueryException'), 'Should group QueryException entries');

            $validationEntries = $errors->get('Illuminate\Validation\ValidationException');
            $this->assertCount(2, $validationEntries);
        } finally {
            config(['loglytics.max_file_size' => $originalMaxSize]);
        }
    }

    // ─── Storage Isolation ───────────────────────────────────────────────────

    public function test_storage_isolation_does_not_affect_real_storage(): void
    {
        $this->assertStringContainsString('/loglytics-test-', $this->testStoragePath);
        $this->assertDirectoryExists($this->testStoragePath . '/logs');

        $logContent = "[2026-07-10 10:00:00] local.ERROR: Isolation test\n";
        $this->createFakeLog('isolation-test.log', $logContent);

        $this->assertFileExists($this->testStoragePath . '/logs/isolation-test.log');
    }
}
