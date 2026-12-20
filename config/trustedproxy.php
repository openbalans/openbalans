<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | IP addresses or networks, separated by commas, of the proxies in front
    | of the application. Only these may tell the address of the visitor and
    | whether HTTPS was used. Laravel reads this file by its name.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
