<?php

return [
    'attempt_window_minutes' => (int) env('LOGIN_SECURITY_ATTEMPT_WINDOW_MINUTES', 15),
    'alert_after_failures' => (int) env('LOGIN_SECURITY_ALERT_AFTER_FAILURES', 3),
    'block_after_failures' => (int) env('LOGIN_SECURITY_BLOCK_AFTER_FAILURES', 5),
    'block_hours' => (int) env('LOGIN_SECURITY_BLOCK_HOURS', 24),
];
