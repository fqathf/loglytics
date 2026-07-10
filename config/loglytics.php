<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Log Viewer Route Configurations
    |--------------------------------------------------------------------------
    |
    | Di sini Anda dapat menentukan prefix url dan middleware yang akan 
    | membungkus route Loglytics. Anda bisa menambahkan middleware kustom
    | seperti 'admin' atau otentikasi peran khusus.
    |
    */
    'route' => [
        'prefix' => 'log-viewer',
        'middleware' => ['web', 'auth'],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Model & Database Configuration
    |--------------------------------------------------------------------------
    |
    | Menghubungkan log_bug_statuses dengan Model User aplikasi Anda.
    | Anda juga dapat menyesuaikan nama tabel dan tipe kunci utama (id/uuid).
    |
    */
    'database' => [
        'user_model' => \App\Models\User::class,
        'user_primary_key_type' => 'bigInteger', // Pilihan: 'bigInteger', 'uuid', 'integer'
        'table_name' => 'log_bug_statuses',
    ],

    /*
    |--------------------------------------------------------------------------
    | Log File Configurations
    |--------------------------------------------------------------------------
    |
    | Pengaturan batas file log yang akan diproses oleh parser.
    |
    */
    'max_file_size' => 20971520, // 20 MB dalam bytes
    'max_entries' => 2000,       // Maksimal entri log yang diproses dalam sekali load
];
