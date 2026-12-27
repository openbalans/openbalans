<?php

declare(strict_types=1);

// What vendor/composer/installed.php would hold with this invented package installed.
return [
    'root' => ['name' => 'invented/application', 'pretty_version' => 'dev-main', 'type' => 'project', 'install_path' => __DIR__],
    'versions' => [
        'openbalans/example-link' => ['pretty_version' => '1.0.0', 'version' => '1.0.0.0', 'type' => 'openbalans-extension', 'install_path' => __DIR__.'/Link'],
    ],
];
