<?php

namespace Fqathf\Loglytics\Tests\Feature;

use Fqathf\Loglytics\Models\LogBugStatus;
use Fqathf\Loglytics\Services\LogViewerService;
use Fqathf\Loglytics\Tests\TestCase;

class LogViewerControllerTest extends TestCase
{
    protected string $logContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logContent = <<<'LOG'
[2026-07-12 10:00:00] local.ERROR: InvalidArgumentException Test {"exception":"[object] (InvalidArgumentException(code: 0): Test error at /app/Controller.php:42)"}
[2026-07-12 10:01:00] local.ERROR: QueryException Test {"exception":"[object] (Illuminate\Database\QueryException(code: 0): Query failed at /app/Service.php:15)"}
[2026-07-12 10:02:00] local.WARNING: Deprecated function {"exception":"[object] (ErrorException(code: 0): Deprecated at /app/Helper.php:10)"}
LOG;
        $this->createFakeLog('laravel.log', $this->logContent);
    }

    public function test_index_returns_view_with_statistics(): void
    {
        $response = $this->get(route('loglytics.index'));
        $response->assertStatus(200);
        $response->assertViewIs('loglytics::index');
        $response->assertViewHas('statistics');
        $response->assertViewHas('logFiles');
        $response->assertViewHas('currentFile', 'laravel.log');
    }

    public function test_index_with_empty_log_file(): void
    {
        $this->createFakeLog('empty.log', '');
        $response = $this->get(route('loglytics.index', ['file' => 'empty.log']));
        $response->assertStatus(200);
        $response->assertViewHas('totalErrors', 0);
    }

    public function test_index_handles_invalid_date_query_without_500(): void
    {
        $response = $this->get(route('loglytics.index', [
            'start_date' => 'not-a-valid-date',
            'end_date' => '9999-99-99',
        ]));

        $response->assertStatus(200);
        $response->assertViewHas('startDate', null);
        $response->assertViewHas('endDate', null);
    }

    public function test_index_filters_by_level_and_propagates_to_summary_links(): void
    {
        $response = $this->get(route('loglytics.index', ['level' => 'WARNING']));
        $response->assertStatus(200);
        $response->assertViewHas('totalErrors', 1);
        $response->assertViewHas('currentLevel', 'WARNING');

        $summaryResponse = $this->getJson(route('loglytics.get-summary', [
            'file' => 'laravel.log',
            'level' => 'WARNING',
        ]));
        $summaryResponse->assertStatus(200);
        $data = $summaryResponse->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('level=WARNING', $data[0]['action']);
    }

    public function test_get_error_summary_returns_json(): void
    {
        $response = $this->getJson(route('loglytics.get-summary', ['file' => 'laravel.log']));
        $response->assertStatus(200);
        $response->assertJsonStructure(['data' => ['*' => ['no', 'exception_type', 'count', 'severity']]]);
        $this->assertNotEmpty($response->json('data'));
    }

    public function test_get_error_summary_with_nonexistent_file(): void
    {
        $response = $this->getJson(route('loglytics.get-summary', ['file' => 'nonexistent.log']));
        $response->assertStatus(200);
        $response->assertJson(['data' => []]);
    }

    public function test_detail_returns_view_for_valid_exception(): void
    {
        $exception = base64_encode('InvalidArgumentException');
        $response = $this->get(route('loglytics.detail', ['file' => 'laravel.log', 'exception' => $exception]));
        $response->assertStatus(200);
        $response->assertViewIs('loglytics::detail');
        $response->assertViewHas('exceptionType', 'InvalidArgumentException');
    }

    public function test_detail_safely_encodes_namespaced_exception_in_js(): void
    {
        $exception = base64_encode('Illuminate\Database\QueryException');
        $response = $this->get(route('loglytics.detail', ['file' => 'laravel.log', 'exception' => $exception]));
        $response->assertStatus(200);
        // Backslashes must be JSON-escaped in inline JS (not raw '\D' / '\Q')
        $response->assertSee('"Illuminate\\\\Database\\\\QueryException"', false);
    }

    public function test_detail_redirects_when_exception_is_empty_or_invalid_base64(): void
    {
        $response = $this->get(route('loglytics.detail', ['file' => 'laravel.log', 'exception' => '']));
        $response->assertRedirect();

        $invalidBase64 = $this->get(route('loglytics.detail', ['file' => 'laravel.log', 'exception' => '!!!not-base64!!!']));
        $invalidBase64->assertRedirect();
    }

    public function test_get_error_detail_returns_grouped_json(): void
    {
        $exception = base64_encode('InvalidArgumentException');
        $response = $this->getJson(route('loglytics.get-detail', ['file' => 'laravel.log', 'exception' => $exception]));
        $response->assertStatus(200);
        $response->assertJsonStructure(['data' => ['*' => ['no', 'datetime', 'level', 'occurrence_count', 'hashes']]]);
        $this->assertNotEmpty($response->json('data'));
    }

    public function test_show_returns_json_for_ajax_and_view_for_html(): void
    {
        $service = $this->app->make(LogViewerService::class);
        $parsed = $service->parseLogFile('laravel.log');
        $firstEntry = $parsed['errors']->first()->first();

        $ajaxResponse = $this->getJson(
            route('loglytics.show', ['file' => 'laravel.log', 'hash' => $firstEntry['hash']]),
            ['X-Requested-With' => 'XMLHttpRequest']
        );
        $ajaxResponse->assertStatus(200);
        $ajaxResponse->assertJsonStructure(['datetime', 'level', 'message', 'hash']);

        $htmlResponse = $this->get(route('loglytics.show', ['file' => 'laravel.log', 'hash' => $firstEntry['hash']]));
        $htmlResponse->assertStatus(200);
        $htmlResponse->assertViewIs('loglytics::show');
        $htmlResponse->assertViewHas('logDetail');
    }

    public function test_show_returns_404_for_nonexistent_hash(): void
    {
        $response = $this->getJson(route('loglytics.show', ['file' => 'laravel.log', 'hash' => str_repeat('a', 64)]), ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertStatus(404);
    }

    public function test_show_returns_404_for_nonexistent_file(): void
    {
        $response = $this->getJson(route('loglytics.show', ['file' => 'nonexistent.log', 'hash' => str_repeat('a', 64)]), ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertStatus(404);
    }

    public function test_statistics_endpoint_returns_json(): void
    {
        $response = $this->getJson(route('loglytics.statistics', ['file' => 'laravel.log']));
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'total_errors',
            'unique_exceptions',
            'bugs_solved',
            'bugs_open',
            'crash_free_rate',
            'chart' => ['crash_free_labels', 'crash_free_data', 'trend_labels', 'trend_datasets'],
        ]);
    }

    public function test_download_returns_file_or_404(): void
    {
        $ok = $this->get(route('loglytics.download', ['file' => 'laravel.log']));
        $ok->assertStatus(200);
        $ok->assertDownload('laravel.log');

        $missing = $this->get(route('loglytics.download', ['file' => 'missing.log']));
        $missing->assertStatus(404);
    }

    public function test_archive_archives_laravel_log_and_rejects_other_files(): void
    {
        $this->createFakeLog('other.log', $this->logContent);

        $rejected = $this->postJson(route('loglytics.archive'), ['file' => 'other.log']);
        $rejected->assertStatus(400);
        $rejected->assertJson(['success' => false]);

        $archived = $this->postJson(route('loglytics.archive'), ['file' => 'laravel.log']);
        $archived->assertStatus(200);
        $archived->assertJson(['success' => true]);
        $this->assertSame('', file_get_contents($this->testStoragePath . '/logs/laravel.log'));
    }

    public function test_toggle_and_bulk_toggle_bug_status_endpoints(): void
    {
        $user = $this->createTestUser();
        $this->actingAs($user);

        $hash1 = hash('sha256', 'controller-toggle-1');
        $hash2 = hash('sha256', 'controller-toggle-2');

        $single = $this->postJson(route('loglytics.toggle-bug-status'), [
            'log_hash' => $hash1,
            'status' => 'solved',
            'notes' => 'Patched controller',
            'exception_type' => 'RuntimeException',
        ]);
        $single->assertStatus(200);
        $single->assertJsonPath('success', true);
        $single->assertJsonPath('data.status', 'solved');
        $single->assertJsonPath('data.solved_by', $user->name);

        $bulk = $this->postJson(route('loglytics.bulk-toggle-bug-status'), [
            'log_hashes' => [$hash1, $hash2],
            'status' => 'open',
            'notes' => 'Reopened in batch',
            'exception_type' => 'RuntimeException',
        ]);
        $bulk->assertStatus(200);
        $bulk->assertJson(['success' => true, 'count' => 2]);

        $this->assertSame(2, LogBugStatus::whereIn('log_hash', [$hash1, $hash2])->where('status', 'open')->count());
    }

    public function test_index_sanitizes_disallowed_extension_to_laravel_log(): void
    {
        $response = $this->get(route('loglytics.index', ['file' => 'test.php']));
        $response->assertStatus(200);
        $response->assertViewHas('currentFile', 'laravel.log');
    }

    public function test_get_error_summary_accepts_log_extension(): void
    {
        $this->createFakeLog('custom.log', $this->logContent);
        $response = $this->getJson(route('loglytics.get-summary', ['file' => 'custom.log']));
        $response->assertStatus(200);
    }
}
