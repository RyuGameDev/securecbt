<?php

return [
    'strict' => (bool) env('EXAM_STRICT_MODE', true),
    'allow_browser' => (bool) env('EXAM_ALLOW_REGULAR_BROWSER', false),
    'heartbeat' => min(60, max(5, (int) env('EXAM_HEARTBEAT_SECONDS', 10))),
    'android' => [
        'enabled' => (bool) env('EXAM_ALLOW_ANDROID_APP', true),
        'releases' => array_values(array_filter(array_map(static fn ($v) => strtolower(trim($v)), explode(',', (string) env('ANDROID_RELEASE_SHA256'))), static fn ($v) => preg_match('/^[a-f0-9]{64}$/D', $v))),
        'package' => env('ANDROID_PACKAGE_NAME'),
        'certificates' => array_values(array_filter(array_map(
            static fn ($value) => strtolower(str_replace(':', '', trim($value))),
            explode(',', (string) env('ANDROID_ALLOWED_SIGNING_CERTIFICATES'))
        ))),
        'minimum' => max(1, (int) env('ANDROID_MINIMUM_APP_VERSION', 1)),
        'supervised' => (bool) env('ANDROID_ALLOW_SUPERVISED_KEYS', false),
        'managed' => (bool) env('ANDROID_MANAGED_MODE', false),
    ],
    'seb' => (bool) env('EXAM_ALLOW_SEB', true) && (bool) env('SEB_ENABLED', true),
];
