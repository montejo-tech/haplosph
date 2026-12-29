<?php

declare(strict_types=1);

return [
    'throttle' => [
        // Failed sign-ins allowed per email address and per IP address inside the decay window.
        'max_attempts' => 5,
        'max_ip_attempts' => 30,
        'decay_minutes' => 15,
    ],
];
