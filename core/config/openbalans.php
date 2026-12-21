<?php

declare(strict_types=1);

return [

    // Seconds that browsers insist on HTTPS after an HTTPS visit.
    'hsts_max_age' => env('HSTS_MAX_AGE', 31536000),

    // IP addresses or networks, separated by commas, of the proxies in front of the application.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

];
