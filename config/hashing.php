<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Password Hashes
    |--------------------------------------------------------------------------
    |
    | Argon2id, because bcrypt ignores everything after 72 bytes. The memory,
    | in KiB, the rounds and the threads follow the OWASP Password Storage
    | Cheat Sheet. People get a new hash when they sign in after a change.
    |
    */

    'driver' => 'argon2id',

    'argon' => [
        'memory' => 19456,
        'threads' => 1,
        'time' => 2,
        'verify' => true,
    ],

];
