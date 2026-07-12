<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Route Configuration
    |--------------------------------------------------------------------------
    |
    | Atur prefix URL, middleware, dan domain untuk route Loglytics.
    | Tambahkan middleware 'auth' dan 'admin' untuk keamanan lebih ketat.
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
    | Konfigurasi otorisasi akses ke log viewer.
    | 
    | - 'gate': Nama gate Laravel yang akan dipanggil (e.g. 'viewLogViewer')
    | - 'allow_only': Array of user IDs yang diizinkan (kosongkan = semua user)
    | - 'redirect_to': Route redirect jika tidak authorized
    |
    */
    'authorization' => [
        'enabled' => false,
        'gate' => null, // e.g. 'viewLogViewer'
        'allow_only' => [], // e.g. [1, 2, 3] atau ['admin']
        'redirect_to' => '/',
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Batasi jumlah request per menit untuk write operations.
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
    | Log File Configurations
    |--------------------------------------------------------------------------
    */
    'log_path' => null, // null = storage_path('logs'), atau absolute path
    'allowed_extensions' => ['log'],
    'max_file_size' => 20971520, // 20 MB
    'max_entries' => 2000,

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | Cache parsed log results untuk performa lebih baik.
    | Set ke false untuk disable caching (berguna untuk development).
    |
    */
    'cache' => [
        'enabled' => true,
        'prefix' => 'loglytics',
        'ttl' => 60, // detik
        'store' => null, // null = default store, atau nama store khusus (e.g. 'redis', 'memcached')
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
