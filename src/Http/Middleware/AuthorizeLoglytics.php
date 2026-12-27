<?php

namespace Fqathf\Loglytics\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeLoglytics
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $config = config('loglytics.authorization', []);

        if (empty($config['enabled'])) {
            return $next($request);
        }

        if ($this->isAuthorized($config)) {
            return $next($request);
        }

        return $this->denyAccess($request, $config);
    }

    /**
     * Determine whether the current user is authorized to access Loglytics.
     *
     * @param  array<string, mixed>  $config
     */
    protected function isAuthorized(array $config): bool
    {
        // Gate-based authorization takes priority when configured
        if (!empty($config['gate']) && is_string($config['gate'])) {
            return Gate::forUser(Auth::user())->allows($config['gate']);
        }

        // Allow-list based authorization
        if (!empty($config['allow_only']) && is_array($config['allow_only'])) {
            $userId = Auth::id();

            if ($userId === null) {
                return false;
            }

            $allowedIds = array_map('strval', $config['allow_only']);

            return in_array((string) $userId, $allowedIds, true);
        }

        // Fail closed when authorization is enabled without any gate or allow-list
        return false;
    }

    /**
     * Deny access with either a redirect (when explicitly configured) or HTTP 403.
     *
     * @param  array<string, mixed>  $config
     */
    protected function denyAccess(Request $request, array $config): Response
    {
        $redirectTo = $config['redirect_to'] ?? null;

        if (
            is_string($redirectTo)
            && $redirectTo !== ''
            && !$request->expectsJson()
            && !$request->ajax()
        ) {
            return redirect($redirectTo);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => 'Unauthorized access to Log Viewer.',
            ], 403);
        }

        abort(403, 'Unauthorized access to Log Viewer.');
    }
}
