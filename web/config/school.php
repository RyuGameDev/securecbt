<?php

$color = static fn (string $key, string $fallback): string => preg_match('/^#[a-f0-9]{6}$/iD', (string) env($key)) ? env($key) : $fallback;
$logo = (string) env('SCHOOL_LOGO', '/branding/logo.svg');

return [
    'version' => '0.1.0-dev',
    'name' => env('SCHOOL_NAME', env('APP_NAME')),
    'short' => env('SCHOOL_SHORT_NAME', env('SCHOOL_NAME')),
    'logo' => preg_match('~^/branding/[a-zA-Z0-9_-]+\.(svg|png|jpg|webp)$~D', $logo) ? $logo : '/branding/logo.svg',
    'npsn' => env('SCHOOL_NPSN'),
    'address' => env('SCHOOL_ADDRESS'),
    'primary' => $color('SCHOOL_PRIMARY_COLOR', '#245582'),
    'secondary' => $color('SCHOOL_SECONDARY_COLOR', '#334155'),
    'admin_label' => env('SCHOOL_ADMIN_LABEL', 'Administrator Sekolah'),
];
