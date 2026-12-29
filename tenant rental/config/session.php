<?php

declare(strict_types=1);

return [
    'name' => 'trms_session',
    // Seconds of inactivity before the session is ended.
    'idle_timeout' => 1800,
    'secure' => (bool) env('SESSION_SECURE', false),
];
