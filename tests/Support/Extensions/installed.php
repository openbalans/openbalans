<?php

declare(strict_types=1);

// What vendor/composer/installed.php would hold with these invented packages installed.
return [
    'root' => ['name' => 'invented/application', 'pretty_version' => 'dev-main', 'type' => 'project', 'install_path' => __DIR__],
    'versions' => [
        'openbalans/example-bank' => ['pretty_version' => '1.2.0', 'version' => '1.2.0.0', 'type' => 'openbalans-extension', 'install_path' => __DIR__.'/Bank'],
        'acme/example-shop' => ['pretty_version' => 'v0.3.1', 'version' => '0.3.1.0', 'type' => 'openbalans-extension', 'install_path' => __DIR__.'/Shop'],
        'acme/example-broken' => ['pretty_version' => '1.0.0', 'version' => '1.0.0.0', 'type' => 'openbalans-extension', 'install_path' => __DIR__.'/Broken'],
        'acme/example-library' => ['pretty_version' => '2.0.0', 'version' => '2.0.0.0', 'type' => 'library', 'install_path' => __DIR__.'/Shop'],
        'acme/example-odd' => ['pretty_version' => '0.0.1', 'version' => '0.0.1.0', 'type' => 'openbalans-extension', 'install_path' => __DIR__.'/Odd'],
        'openbalans/example-reader' => ['pretty_version' => '1.0.0', 'version' => '1.0.0.0', 'type' => 'openbalans-extension', 'install_path' => __DIR__.'/Reader'],
        // Its declaration is the class of another package.
        'acme/example-elsewhere' => ['pretty_version' => '1.0.0', 'version' => '1.0.0.0', 'type' => 'openbalans-extension', 'install_path' => __DIR__.'/Elsewhere'],
        'acme/example-strange-version' => ['pretty_version' => "1.0.0\u{202E}", 'version' => '1.0.0.0', 'type' => 'openbalans-extension', 'install_path' => __DIR__.'/Shop'],
        'acme/example-missing' => ['pretty_version' => '1.0.0', 'version' => '1.0.0.0', 'type' => 'openbalans-extension', 'install_path' => __DIR__.'/Nowhere'],
    ],
];
