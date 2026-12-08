<?php

return [
    'admin' => [
        'name' => env('SHOP365_ADMIN_NAME', 'Shop 365 Administrator'),
        'email' => env('SHOP365_ADMIN_EMAIL'),
        'password' => env('SHOP365_ADMIN_PASSWORD'),
    ],

    'demo' => [
        'enabled' => (bool) env('SHOP365_DEMO_DATA', false),
    ],

    'backup' => [
        'path' => env('SHOP365_BACKUP_PATH', storage_path('app/backups')),
        'keep_days' => (int) env('SHOP365_BACKUP_KEEP_DAYS', 14),
    ],
];
