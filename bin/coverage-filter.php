<?php

declare(strict_types=1);

// Load with auto_prepend_file when measuring coverage. Xdebug only skips code that is loaded after its filter is set,
// and PHPUnit sets it when most of Pest and PHPUnit is loaded. Xdebug then follows every branch in those too, which
// makes tests slower as the run goes on.

if (function_exists('xdebug_set_filter') && in_array('coverage', xdebug_info('mode'), true)) {
    $root = dirname(__DIR__);
    $folders = simplexml_load_file($root.'/phpunit.xml')->xpath('source/include/directory');

    xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, array_map(fn (SimpleXMLElement $folder): string => "{$root}/{$folder}/", $folders));

    unset($root, $folders);
}
