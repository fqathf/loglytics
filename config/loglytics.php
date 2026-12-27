<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Route Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the URL prefix, middleware stack, and optional domain for
    | Loglytics routes. Add 'auth' or custom middleware for strict access.
    |
    */
    'route' => [
        'prefix' => 'log-viewer',
        'middleware' => ['web', 'auth'],
        'domain' => null, // e.g. 'logs.example.com'
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | Control who can access the log viewer. When 'enabled' is true, access
    | fails closed unless granted by 'gate' or 'allow_only'.
    |
    | - 'gate': Laravel Gate ability name (e.g. 'viewLogViewer')
    | - 'allow_only': Array of allowed user IDs (integers or UUID strings)
    | - 'redirect_to': Optional redirect URL for unauthorized web requests
    |                  (leave null to return HTTP 403 Forbidden)
    |
    */
    'authorization' => [
        'enabled' => false,
        'gate' => null, // e.g. 'viewLogViewer'
        'allow_only' => [], // e.g. [1, 2, 3] or ['550e8400-e29b-41d4-a716-446655440000']
        'redirect_to' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Limit requests per decay window for write operations (archive, status).
    |
    */
    'rate_limit' => [
        'max_attempts' => 30,
        'decay_minutes' => 1,
    ],

    /*
    |--------------------------------------------------------------------------
    | User Model & Database Configuration
    |--------------------------------------------------------------------------
    */
    'database' => [
        'user_model' => \App\Models\User::class,
        'user_primary_key_type' => 'bigInteger', // 'bigInteger', 'uuid', 'integer'
        'table_name' => 'log_bug_statuses',
    ],

    /*
    |--------------------------------------------------------------------------
    | Log File Configuration
    |--------------------------------------------------------------------------
    */
    'log_path' => null, // null = storage_path('logs'), or an absolute path
    'allowed_extensions' => ['log'],
    'max_file_size' => 20971520, // 20 MB
    'max_entries' => 2000,

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | Cache parsed log results for faster dashboard loads. Invalidated
    | automatically on status changes, archiving, or file modifications.
    |
    */
    'cache' => [
        'enabled' => true,
        'prefix' => 'loglytics',
        'ttl' => 60, // seconds
        'store' => null, // null = default cache store, or a dedicated store (e.g. 'redis')
    ],

    /*
    |--------------------------------------------------------------------------
    | Export
    |--------------------------------------------------------------------------
    */
    'export' => [
        'max_rows' => 5000,
        'delimiter' => ',',
    ],
];
