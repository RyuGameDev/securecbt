<?php

return [
    'audit_days' => max(30, (int) env('AUDIT_RETENTION_DAYS', 365)),
    'security_days' => max(30, (int) env('SECURITY_RETENTION_DAYS', 180)),
    'automatic' => (bool) env('PRIVACY_AUTO_PRUNE', false),
    'hold' => (bool) env('PRIVACY_RETENTION_HOLD', false),
];
