<?php

namespace Fqathf\Loglytics\Tests\Feature;

use Fqathf\Loglytics\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class RouteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createFakeLog('laravel.log', "[2026-07-12 10:00:00] local.ERROR: Test\n");
    }

    public function test_all_loglytics_routes_are_registered(): void
    {
        $expectedRoutes = [
            'loglytics.index', 'loglytics.detail', 'loglytics.show',
            'loglytics.download', 'loglytics.export', 'loglytics.get-summary',
            'loglytics.get-detail', 'loglytics.statistics', 'loglytics.archive',
            'loglytics.toggle-bug-status', 'loglytics.bulk-toggle-bug-status',
        ];

        foreach ($expectedRoutes as $routeName) {
            $this->assertTrue(Route::has($routeName), "Route [{$routeName}] is not registered.");
        }
    }

    public function test_routes_use_configured_prefix(): void
    {
        $prefix = config('loglytics.route.prefix', 'log-viewer');
        // Verify by checking the actual URL generated
        $url = route('loglytics.index');
        $this->assertStringContainsString('/' . $prefix, $url);
    }

    public function test_read_routes_use_get_method(): void
    {
        $getRoutes = ['loglytics.index', 'loglytics.detail', 'loglytics.show', 'loglytics.download', 'loglytics.export', 'loglytics.get-summary', 'loglytics.get-detail', 'loglytics.statistics'];

        foreach ($getRoutes as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Route [{$routeName}] not found.");
            $this->assertContains('GET', $route->methods(), "Route [{$routeName}] should use GET.");
        }
    }

    public function test_write_routes_use_post_method(): void
    {
        $postRoutes = ['loglytics.archive', 'loglytics.toggle-bug-status', 'loglytics.bulk-toggle-bug-status'];

        foreach ($postRoutes as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Route [{$routeName}] not found.");
            $this->assertContains('POST', $route->methods(), "Route [{$routeName}] should use POST.");
        }
    }

    public function test_index_route_returns_200(): void
    {
        $response = $this->get(route('loglytics.index'));
        $response->assertStatus(200);
    }

    public function test_get_summary_route_returns_json(): void
    {
        $response = $this->getJson(route('loglytics.get-summary'));
        $response->assertStatus(200);
        $response->assertJsonStructure(['data']);
    }

    public function test_archive_route_requires_post(): void
    {
        $response = $this->get(route('loglytics.archive'));
        $response->assertStatus(405);
    }

    public function test_toggle_bug_status_route_requires_post(): void
    {
        $response = $this->get(route('loglytics.toggle-bug-status'));
        $response->assertStatus(405);
    }
}
