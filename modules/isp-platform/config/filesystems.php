<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
        ],
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],
    ],

    // A deployment may serve either public/ or public_html/. `php artisan storage:link`
    // provisions both targets so public uploads work whichever directory the host serves.
    'links' => [
        public_path('storage') => storage_path('app/public'),
        base_path('public_html/storage') => storage_path('app/public'),
    ],
];
