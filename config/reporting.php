<?php

return [
    'disk' => env('REPORT_DISK', 'local'),
    'retention_days' => (int) env('REPORT_RETENTION_DAYS', 30),
    'max_rows' => (int) env('REPORT_MAX_ROWS', 5000),
    'stale_after_minutes' => (int) env('REPORT_STALE_AFTER_MINUTES', 10),
];
