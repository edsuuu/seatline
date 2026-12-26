<?php

declare(strict_types=1);

return [
    'default' => env('LOG_CHANNEL', 'seatline'),
    'channels' => [
        'seatline' => [
            'driver' => 'daily',
            'path' => storage_path('logs/seatline.log'),
            'level' => env('LOG_LEVEL', 'info'),
            'days' => 14,
            'replace_placeholders' => true,
        ],
    ],
];
