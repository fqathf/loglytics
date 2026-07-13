<?php

namespace Fqathf\Loglytics\Tests\Feature;

use Fqathf\Loglytics\Tests\TestCase;

class CsvExportTest extends TestCase
{
    protected string $logContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logContent = <<<'LOG'
[2026-07-12 10:00:00] local.ERROR: First error {"exception":"[object] (InvalidArgumentException(code: 0): First error at /app/Controller.php:10)"}
[2026-07-12 10:01:00] local.WARNING: Second warning {"exception":"[object] (ErrorException(code: 0): Second warning at /app/Service.php:20)"}
[2026-07-12 10:02:00] local.ERROR: Third error {"exception":"[object] (QueryException(code: 0): Third error at /app/Model.php:30)"}
LOG;
        $this->createFakeLog('laravel.log', $this->logContent);
    }

    public function test_export_route_is_registered(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('loglytics.export'));
    }

    public function test_export_route_uses_get_method(): void
    {
        $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName('loglytics.export');
        $this->assertContains('GET', $route->methods());
    }

    public function test_parsed_log_entries_match_csv_data(): void
    {
        $service = $this->app->make(\Fqathf\Loglytics\Services\LogViewerService::class);
        $parsed = $service->parseLogFile('laravel.log');
        $entries = $parsed['errors']->flatten(1);

        $this->assertCount(3, $entries);
        $this->assertEquals('First error', $entries[0]['message']);
        $this->assertEquals('Second warning', $entries[1]['message']);
        $this->assertEquals('Third error', $entries[2]['message']);
    }

    public function test_parsed_entries_have_required_csv_fields(): void
    {
        $service = $this->app->make(\Fqathf\Loglytics\Services\LogViewerService::class);
        $parsed = $service->parseLogFile('laravel.log');
        $entries = $parsed['errors']->flatten(1);

        foreach ($entries as $entry) {
            $this->assertArrayHasKey('datetime', $entry);
            $this->assertArrayHasKey('level', $entry);
            $this->assertArrayHasKey('exception_type', $entry);
            $this->assertArrayHasKey('message', $entry);
            $this->assertArrayHasKey('bug_status', $entry);
        }
    }

    public function test_level_filter_reduces_entries(): void
    {
        $service = $this->app->make(\Fqathf\Loglytics\Services\LogViewerService::class);
        $all = $service->parseLogFile('laravel.log');
        $errors = $service->parseLogFile('laravel.log', null, null, 'ERROR');

        $this->assertEquals(3, $all['total']);
        $this->assertEquals(2, $errors['total']); // 2 ERROR entries
    }

    public function test_empty_log_returns_no_entries(): void
    {
        $this->createFakeLog('empty.log', '');
        $service = $this->app->make(\Fqathf\Loglytics\Services\LogViewerService::class);
        $parsed = $service->parseLogFile('empty.log');

        $this->assertEquals(0, $parsed['total']);
        $this->assertCount(0, $parsed['summary']);
    }
}
