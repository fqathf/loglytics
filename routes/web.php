<?php

use Fqathf\Loglytics\Http\Controllers\LogViewerController;
use Fqathf\Loglytics\Http\Middleware\AuthorizeLoglytics;
use Illuminate\Support\Facades\Route;

$middleware = config('loglytics.route.middleware', ['web', 'auth']);
if (!is_array($middleware)) {
    $middleware = [$middleware];
}
$middleware[] = AuthorizeLoglytics::class;

Route::prefix(config('loglytics.route.prefix', 'log-viewer'))
    ->middleware($middleware)
    ->domain(config('loglytics.route.domain'))
    ->name('loglytics.')
    ->group(function () {
        // Read routes
        Route::get('/', [LogViewerController::class, 'index'])->name('index');
        Route::get('/detail', [LogViewerController::class, 'detail'])->name('detail');
        Route::get('/show', [LogViewerController::class, 'show'])->name('show');
        Route::get('/download', [LogViewerController::class, 'download'])->name('download');
        Route::get('/export', [LogViewerController::class, 'export'])->name('export');

        // API endpoints (read)
        Route::get('/api/summary', [LogViewerController::class, 'getErrorSummary'])->name('get-summary');
        Route::get('/api/detail', [LogViewerController::class, 'getErrorDetail'])->name('get-detail');
        Route::get('/api/statistics', [LogViewerController::class, 'statistics'])->name('statistics');

        // Write routes (rate limited)
        $rateLimit = config('loglytics.rate_limit.max_attempts', 30);
        $decay = config('loglytics.rate_limit.decay_minutes', 1);

        Route::middleware(['throttle:' . $rateLimit . ',' . $decay])->group(function () {
            Route::post('/archive', [LogViewerController::class, 'archive'])->name('archive');
            Route::post('/toggle-bug-status', [LogViewerController::class, 'toggleBugStatus'])->name('toggle-bug-status');
            Route::post('/bulk-toggle-bug-status', [LogViewerController::class, 'bulkToggleBugStatus'])->name('bulk-toggle-bug-status');
        });
    });
