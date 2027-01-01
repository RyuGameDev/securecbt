<?php

return [
    'disk' => env('MEDIA_DISK', 'local'),
    'limit' => min(10, max(1, (int) env('MEDIA_MAX_UPLOAD_MB', 5))),
    'compress' => (bool) env('MEDIA_COMPRESS', true),
    'cache' => (bool) env('MEDIA_CACHE_ENABLED', true),
    'telegram' => [
        'approved' => (bool) env('TELEGRAM_MEDIA_APPROVED', false),
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'chat' => env('TELEGRAM_CHAT_ID'),
    ],
];
