<?php

return [
    // Independent local Monolog channel; never add this sink to the default stack.
    'path' => storage_path(env('APP_ENV') === 'testing' ? 'logs/testing/security.log' : 'logs/security.log'),
    // Number of daily files retained by rotation, clamped to 1-90 by the logger.
    'days' => (int) env('SECURITY_LOG_DAYS', 30),
];
