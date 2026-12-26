<?php

declare(strict_types=1);

// What an extension may and may not do, as the screen shows it before turning it on (ADR-0017).
return [
    'may' => [
        'read' => 'See data in the administrations it is on for, including the names of their members.',
        'propose' => 'Make proposals, which somebody still has to approve.',
        'post' => 'Post final entries.',
        'manage' => 'Manage settings of the administration, such as accounts and journals.',
        'internet' => 'Contact a service on the internet.',
    ],
    'may_not' => [
        'read' => 'See no data.',
        'propose' => 'Make no proposals.',
        'post' => 'Post nothing final.',
        'manage' => 'Manage no settings of the administration.',
        'internet' => 'Contact no service on the internet.',
        'people' => 'Never add, change or remove people.',
        'rights' => 'Never give or take away rights or roles.',
        'extensions' => 'Never turn other extensions on or off.',
    ],
];
