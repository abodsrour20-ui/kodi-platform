<?php

return [
    'default' => env('BROADCAST_CONNECTION', 'null'),
    'connections' => [
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST', '127.0.0.1'),
                'port' => env('REVERB_PORT', 8080),
                'scheme' => strtolower((string) env('REVERB_SCHEME', 'http')),
                'useTLS' => strtolower((string) env('REVERB_SCHEME', 'http')) === 'https',
                // البث متزامن داخل الطلب: خادم Reverb/Pusher بطيء أو
                // ميت لا يحجز طلب المستخدم أكثر من 3 ثوانٍ.
                'timeout' => 3,
            ],
        ],
        'log' => ['driver' => 'log'],
        'null' => ['driver' => 'null'],
    ],
];
