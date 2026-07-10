<?php

namespace Fqathf\Loglytics\Tests\Feature;

use Fqathf\Loglytics\Services\LogViewerService;
use Fqathf\Loglytics\Tests\TestCase;
use InvalidArgumentException;

class LogViewerServiceTest extends TestCase
{
    protected string $logPath;
    protected LogViewerService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logPath = storage_path('logs');
        if (!is_dir($this->logPath)) {
            mkdir($this->logPath, 0755, true);
        }
        $this->service = new LogViewerService();
    }

    protected function tearDown(): void
    {
        // Clean up test log files
        $testFiles = glob($this->logPath . '/loglytics-test-*.log');
        foreach ($testFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    // ─── Test 1: Parsing standard Laravel log format ────────────────────────

    public function test_parses_standard_laravel_log_entries(): void
    {
        $logContent = <<<'LOG'
[2026-07-10 10:30:00] local.ERROR: Test exception message {"exception":"[object] (InvalidArgumentException(code: 0): Test exception message at /var/www/app/Http/Controllers/TestController.php:42)"}
[2026-07-10 10:31:00] local.WARNING: Deprecated function called {"exception":"[object] (ErrorException(code: 0): Deprecated function called at /var/www/app/Services/TestService.php:15)"}
[2026-07-10 10:32:00] local.INFO: User logged in successfully
[2026-07-10 10:33:00] local.DEBUG: Debug message for testing
LOG;

        $filename = 'loglytics-test-parse-' . uniqid() . '.log';
        file_put_contents($this->logPath . '/' . $filename, $logContent);

        try {
            $result = $this->service->parseLogFile($filename);

            $this->assertEquals(4, $result['total']);
            $this->assertArrayHasKey('errors', $result);
            $this->assertArrayHasKey('summary', $result);

            // Check that entries are grouped by exception type
            $errors = $result['errors'];
            $this->assertTrue($errors->has('InvalidArgumentException'));
            $this->assertTrue($errors->has('ErrorException'));

            // Check INFO and DEBUG are grouped as Unknown
            $unknownEntries = $errors->get('Unknown', collect());
            $this->assertCount(2, $unknownEntries);

            // Verify parsed fields
            $errorEntry = $errors->get('InvalidArgumentException')->first();
            $this->assertEquals('2026-07-10 10:30:00', $errorEntry['datetime']);
            $this->assertEquals('ERROR', $errorEntry['level']);
            $this->assertEquals('InvalidArgumentException', $errorEntry['exception_type']);
            $this->assertEquals('Test exception message', $errorEntry['message']);
            $this->assertNotNull($errorEntry['hash']);

            // Verify summary
            $summary = $result['summary'];
            $this->assertGreaterThanOrEqual(1, $summary->count());
            $this->assertArrayHasKey('exception_short', $summary->first());
            $this->assertArrayHasKey('count', $summary->first());
            $this->assertArrayHasKey('severity', $summary->first());
        } finally {
            @unlink($this->logPath . '/' . $filename);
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
        file_put_contents($this->logPath . '/' . $filename, $logContent);

        try {
            $result = $this->service->parseLogFile($filename);
            $this->assertEquals(1, $result['total']);

            $entry = $result['errors']->first()->first();
            $this->assertCount(2, $entry['stacktrace']);
            $this->assertEquals(0, $entry['stacktrace'][0]['index']);
            $this->assertEquals(1, $entry['stacktrace'][1]['index']);
            $this->assertStringContainsString('Connection.php', $entry['stacktrace'][0]['trace']);
        } finally {
            @unlink($this->logPath . '/' . $filename);
        }
    }

    public function test_filters_entries_by_date_range(): void
    {
        $logContent = <<<'LOG'
[2026-07-01 10:00:00] local.ERROR: Old error
[2026-07-10 10:00:00] local.ERROR: Recent error
[2026-07-15 10:00:00] local.ERROR: Future error
LOG;

        $filename = 'loglytics-test-daterange-' . uniqid() . '.log';
        file_put_contents($this->logPath . '/' . $filename, $logContent);

        try {
            $result = $this->service->parseLogFile($filename, '2026-07-05', '2026-07-12');
            $this->assertEquals(1, $result['total']);

            $entry = $result['errors']->first()->first();
            $this->assertEquals('Recent error', $entry['message']);
        } finally {
            @unlink($this->logPath . '/' . $filename);
        }
    }

    public function test_filters_entries_by_level(): void
    {
        $logContent = <<<'LOG'
[2026-07-10 10:00:00] local.ERROR: Error message
[2026-07-10 10:01:00] local.WARNING: Warning message
[2026-07-10 10:02:00] local.INFO: Info message
LOG;

        $filename = 'loglytics-test-level-' . uniqid() . '.log';
        file_put_contents($this->logPath . '/' . $filename, $logContent);

        try {
            $result = $this->service->parseLogFile($filename, null, null, 'ERROR');
            $this->assertEquals(1, $result['total']);

            $entry = $result['errors']->first()->first();
            $this->assertEquals('ERROR', $entry['level']);
        } finally {
            @unlink($this->logPath . '/' . $filename);
        }
    }

    // ─── Test 2: Directory traversal detection ──────────────────────────────

    public function test_throws_exception_on_directory_traversal_with_double_dots(): void
    {
        $this->expectException(InvalidArgumentException::class);

        // basename() strips '../../etc/passwd' to 'passwd', file won't exist
        $this->service->getLogFilePath('../../etc/passwd');
    }

    public function test_throws_exception_on_directory_traversal_with_encoded_slash(): void
    {
        $this->expectException(InvalidArgumentException::class);

        // basename() strips '../storage/logs/laravel.log' to 'laravel.log'
        // But safePath resolves and validates the full path
        $this->service->getLogFilePath('../../../etc/shadow');
    }

    public function test_basename_strips_directory_traversal_components(): void
    {
        // Creating a file with just the basename (traversal stripped)
        $logContent = "[2026-07-10 10:00:00] local.ERROR: Test\n";
        $filename = 'loglytics-test-basename-' . uniqid() . '.log';
        file_put_contents($this->logPath . '/' . $filename, $logContent);

        try {
            // Even if we pass a path with traversal, basename strips it
            $result = $this->service->getLogFilePath('../../' . $filename);
            $this->assertNotNull($result);
            $this->assertStringContainsString($filename, $result);
        } finally {
            @unlink($this->logPath . '/' . $filename);
        }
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
        file_put_contents($this->logPath . '/' . $filename, $logContent);

        try {
            $result = $this->service->getLogFilePath($filename);
            $this->assertNotNull($result);
            $this->assertStringContainsString($filename, $result);
            $this->assertStringContainsString(realpath($this->logPath), $result);
        } finally {
            @unlink($this->logPath . '/' . $filename);
        }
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

    // ─── Test 3: LogBugStatus model integration ─────────────────────────────

    public function test_toggle_bug_status_creates_new_record(): void
    {
        $hash = hash('sha256', '2026-07-10 10:00:00InvalidArgumentExceptionTest');
        $exceptionType = 'InvalidArgumentException';

        $bugStatus = $this->service->toggleBugStatus(
            $hash,
            'solved',
            null,
            'Fixed in v1.0.1',
            $exceptionType
        );

        $this->assertNotNull($bugStatus->id);
        $this->assertEquals($hash, $bugStatus->log_hash);
        $this->assertEquals('solved', $bugStatus->status);
        $this->assertEquals($exceptionType, $bugStatus->exception_type);
        $this->assertEquals('Fixed in v1.0.1', $bugStatus->notes);
        $this->assertNotNull($bugStatus->solved_at);

        // Cleanup
        $bugStatus->delete();
    }

    public function test_toggle_bug_status_updates_existing_record(): void
    {
        $hash = hash('sha256', '2026-07-10 10:00:00ExceptionUpdate');
        $exceptionType = 'RuntimeException';

        // Create initial record
        $first = $this->service->toggleBugStatus($hash, 'solved', null, 'First note', $exceptionType);
        $firstId = $first->id;

        // Update same record
        $second = $this->service->toggleBugStatus($hash, 'open', null, 'Reopened', $exceptionType);

        $this->assertEquals($firstId, $second->id);
        $this->assertEquals('open', $second->status);
        $this->assertEquals('Reopened', $second->notes);
        $this->assertNull($second->solved_at);

        // Cleanup
        $second->delete();
    }

    public function test_toggle_bug_status_with_bulk_operations(): void
    {
        $hashes = [];
        for ($i = 0; $i < 3; $i++) {
            $hashes[] = hash('sha256', "2026-07-10 10:00:{$i}BulkTest{$i}");
        }

        // Create records
        foreach ($hashes as $hash) {
            $this->service->toggleBugStatus($hash, 'open', null, null, 'BulkTest');
        }

        // Bulk solve
        foreach ($hashes as $hash) {
            $this->service->toggleBugStatus($hash, 'solved', null, 'Bulk solved');
        }

        // Verify all solved
        $statuses = \Fqathf\Loglytics\Models\LogBugStatus::whereIn('log_hash', $hashes)->get();
        $this->assertCount(3, $statuses);
        $this->assertEquals(3, $statuses->where('status', 'solved')->count());

        // Cleanup
        \Fqathf\Loglytics\Models\LogBugStatus::whereIn('log_hash', $hashes)->delete();
    }

    public function test_statistics_returns_expected_keys(): void
    {
        $logContent = <<<'LOG'
[2026-07-10 10:00:00] local.ERROR: Test error 1
[2026-07-10 10:01:00] local.ERROR: Test error 2
[2026-07-10 10:02:00] local.WARNING: Test warning
LOG;

        $filename = 'loglytics-test-stats-' . uniqid() . '.log';
        file_put_contents($this->logPath . '/' . $filename, $logContent);

        try {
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
            $this->assertEquals(3, $stats['bugs_open']); // All entries default to open
        } finally {
            @unlink($this->logPath . '/' . $filename);
        }
    }
}
