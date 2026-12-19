<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Pest only finds classes under an exact PSR-4 root, so every namespace is listed in full.
$allowed = [
    'Contracts' => [],
    'Ui' => [],
    'Platform' => ['Contracts'],
    'Ledger' => ['Contracts', 'Platform'],
    'Api' => ['Contracts', 'Platform', 'Ledger'],
    'Mcp' => ['Contracts', 'Platform', 'Ledger'],
];

$packages = array_keys($allowed);
$namespaces = ['App', ...array_map(fn (string $name): string => "Openbalans\\{$name}", $packages)];

it('covers every package', function () use ($packages): void {
    $directories = array_map(basename(...), (array) glob(dirname(__DIR__, 2).'/packages/*', GLOB_ONLYDIR));

    expect(array_map(ucfirst(...), $directories))->toEqualCanonicalizing($packages);
});

foreach ($allowed as $package => $dependencies) {
    $forbidden = array_map(
        fn (string $name): string => "Openbalans\\{$name}",
        array_values(array_diff($packages, $dependencies, [$package])),
    );

    arch("{$package} only depends on allowed packages")
        ->expect("Openbalans\\{$package}")
        ->not->toUse($forbidden);
}

foreach ($namespaces as $namespace) {
    arch("{$namespace} uses strict types")
        ->expect($namespace)
        ->toUseStrictTypes();

    arch("{$namespace} has no debugging or environment calls")
        ->expect($namespace)
        ->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'env']);
}

// Extensions are not autoloaded by the core, so their source is read directly.
it('keeps extensions away from everything but contracts and ui (ARC-1, DS-1)', function (): void {
    $files = Finder::create()->files()->name('*.php')->exclude('vendor')->in(dirname(__DIR__, 2).'/extensions');
    $violations = [];

    foreach ($files as $file) {
        if (preg_match('/Openbalans\\\\+(Api|Ledger|Mcp|Platform|Contracts\\\\+Money\\\\+(Input|RefusesSerialization))\b/', $file->getContents()) === 1) {
            $violations[] = $file->getRelativePathname();
        }
    }

    expect($violations)->toBe([]);
});
