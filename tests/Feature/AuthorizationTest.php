<?php

namespace Fqathf\Loglytics\Tests\Feature;

use Fqathf\Loglytics\Tests\TestCase;
use Illuminate\Support\Facades\Gate;

class AuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createFakeLog('laravel.log', "[2026-07-12 10:00:00] local.ERROR: Test\n");
    }

    // ─── Gate-based authorization ────────────────────────────────────────────

    public function test_gate_deny_returns_403(): void
    {
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => 'loglytics-test-gate']);

        Gate::define('loglytics-test-gate', fn () => false);

        $response = $this->get(route('loglytics.index'));

        $response->assertStatus(403);
    }

    public function test_gate_allow_returns_200(): void
    {
        $user = $this->createTestUser();
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => 'loglytics-test-allow-gate']);

        Gate::define('loglytics-test-allow-gate', fn ($authUser) => $authUser !== null && $authUser->id === $user->id);

        $this->actingAs($user);
        $response = $this->get(route('loglytics.index'));

        $response->assertStatus(200);
    }

    // ─── Allow-list authorization ────────────────────────────────────────────

    public function test_allow_list_deny_returns_403(): void
    {
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => null]);
        config(['loglytics.authorization.allow_only' => [999]]);

        $response = $this->get(route('loglytics.index'));

        $response->assertStatus(403);
    }

    public function test_allow_list_does_not_allow_guest_when_zero_is_in_list(): void
    {
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => null]);
        config(['loglytics.authorization.allow_only' => [0, '']]);

        $response = $this->get(route('loglytics.index'));

        $response->assertStatus(403);
    }

    public function test_allow_list_allow_returns_200(): void
    {
        $user = $this->createTestUser();
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => null]);
        config(['loglytics.authorization.allow_only' => [$user->id]]);

        $this->actingAs($user);

        $response = $this->get(route('loglytics.index'));

        $response->assertStatus(200);
    }

    public function test_allow_list_matches_string_and_int_ids(): void
    {
        $user = $this->createTestUser();
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => null]);
        config(['loglytics.authorization.allow_only' => [(string) $user->id]]);

        $this->actingAs($user);

        $response = $this->get(route('loglytics.index'));

        $response->assertStatus(200);
    }

    // ─── Fail-closed & redirect_to ───────────────────────────────────────────

    public function test_enabled_without_gate_or_allow_list_fails_closed(): void
    {
        $user = $this->createTestUser();
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => null]);
        config(['loglytics.authorization.allow_only' => []]);

        $this->actingAs($user);
        $response = $this->get(route('loglytics.index'));

        $response->assertStatus(403);
    }

    public function test_redirect_to_redirects_web_requests_when_configured(): void
    {
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => 'loglytics-redirect-gate']);
        config(['loglytics.authorization.redirect_to' => '/login']);

        Gate::define('loglytics-redirect-gate', fn () => false);

        $webResponse = $this->get(route('loglytics.index'));
        $webResponse->assertRedirect('/login');

        // JSON/AJAX requests still get HTTP 403 JSON instead of HTML redirect
        $jsonResponse = $this->getJson(route('loglytics.get-summary'));
        $jsonResponse->assertStatus(403);
        $jsonResponse->assertJson(['message' => 'Unauthorized access to Log Viewer.']);
    }

    // ─── Authorization disabled ─────────────────────────────────────────────

    public function test_disabled_authorization_allows_all(): void
    {
        config(['loglytics.authorization.enabled' => false]);

        $response = $this->get(route('loglytics.index'));

        $response->assertStatus(200);
    }

    // ─── Gate fallback deny-by-default ──────────────────────────────────────

    public function test_undefined_gate_deny_by_default(): void
    {
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => 'nonExistentGate']);

        $response = $this->get(route('loglytics.index'));

        $response->assertStatus(403);
    }

    // ─── POST routes also protected ─────────────────────────────────────────

    public function test_gate_blocks_post_routes(): void
    {
        config(['loglytics.authorization.enabled' => true]);
        config(['loglytics.authorization.gate' => 'loglytics-test-gate-block']);

        Gate::define('loglytics-test-gate-block', fn () => false);

        $response = $this->postJson(route('loglytics.archive'), [
            'file' => 'laravel.log',
        ]);

        $response->assertStatus(403);
    }
}
