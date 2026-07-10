<?php

use Illuminate\Support\Facades\Route;
use Fqathf\Loglytics\Http\Controllers\LogViewerController;

Route::prefix(config('loglytics.route.prefix', 'log-viewer'))
    ->middleware(config('loglytics.route.middleware', ['web', 'auth']))
    ->name('loglytics.')
    ->group(function () {

    Route::get('/', [LogViewerController::class, 'index'])->name('index');
    Route::get('/detail', [LogViewerController::class, 'detail'])->name('detail');
    Route::get('/show', [LogViewerController::class, 'show'])->name('show');
    Route::get('/download', [LogViewerController::class, 'download'])->name('download');

    // API Endpoints
    Route::get('/api/summary', [LogViewerController::class, 'getErrorSummary'])->name('get-summary');
    Route::get('/api/detail', [LogViewerController::class, 'getErrorDetail'])->name('get-detail');
    Route::get('/api/statistics', [LogViewerController::class, 'statistics'])->name('statistics');
    
    Route::post('/archive', [LogViewerController::class, 'archive'])->name('archive');
    Route::post('/toggle-bug-status', [LogViewerController::class, 'toggleBugStatus'])->name('toggle-bug-status');
    Route::post('/bulk-toggle-bug-status', [LogViewerController::class, 'bulkToggleBugStatus'])->name('bulk-toggle-bug-status');
});
