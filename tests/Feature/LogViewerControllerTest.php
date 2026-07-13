<?php

namespace Fqathf\Loglytics\Tests\Feature;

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

    public function test_detail_redirects_when_exception_is_empty(): void
    {
        $response = $this->get(route('loglytics.detail', ['file' => 'laravel.log', 'exception' => '']));
        $response->assertRedirect();
    }

    public function test_get_error_detail_returns_grouped_json(): void
    {
        $exception = base64_encode('InvalidArgumentException');
        $response = $this->getJson(route('loglytics.get-detail', ['file' => 'laravel.log', 'exception' => $exception]));
        $response->assertStatus(200);
        $response->assertJsonStructure(['data' => ['*' => ['no', 'datetime', 'level', 'occurrence_count', 'hashes']]]);
        $this->assertNotEmpty($response->json('data'));
    }

    public function test_show_returns_json_for_ajax(): void
    {
        $service = $this->app->make(\Fqathf\Loglytics\Services\LogViewerService::class);
        $parsed = $service->parseLogFile('laravel.log');
        $firstEntry = $parsed['errors']->first()->first();

        $response = $this->getJson(route('loglytics.show', ['file' => 'laravel.log', 'hash' => $firstEntry['hash']]), ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertStatus(200);
        $response->assertJsonStructure(['datetime', 'level', 'message', 'hash']);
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
