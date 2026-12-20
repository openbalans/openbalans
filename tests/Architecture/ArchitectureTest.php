<?php

declare(strict_types=1);

use Openbalans\Platform\SignIns\PasskeyAnswer;
use Openbalans\Platform\SignIns\PasskeyCheck;
use Openbalans\Platform\SignIns\Totp;
use Symfony\Component\Finder\Finder;

// Pest only finds classes under an exact PSR-4 root, so every namespace is listed in full.
$allowed = [
    'Contracts' => [],
    'Ui' => [],
    'Platform' => ['Contracts', 'Ui'],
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

arch('only one class of our own uses google2fa (ADR-0010)')->expect('PragmaRX\Google2FA')->toOnlyBeUsedIn(Totp::class);
arch('only one class of our own uses laravel/passkeys (ADR-0011)')->expect('Laravel\Passkeys')->toOnlyBeUsedIn(PasskeyCheck::class);
arch('only these know webauthn-lib (ADR-0011)')->expect('Webauthn')->toOnlyBeUsedIn([PasskeyAnswer::class, PasskeyCheck::class]);

// The rules above read classes only, and a view names another package as a component or a view.
it('lets views use allowed packages only (ADR-0001)', function () use ($allowed): void {
    $violations = [];

    foreach ($allowed as $package => $dependencies) {
        $views = dirname(__DIR__, 2).'/packages/'.strtolower($package).'/resources/views';

        foreach (is_dir($views) ? Finder::create()->files()->name('*.blade.php')->in($views) : [] as $file) {
            preg_match_all('/(?:<x-|[\'"])([a-z]+)::/', $file->getContents(), $matches);

            foreach (array_diff(array_unique($matches[1]), array_map(strtolower(...), [$package, ...$dependencies])) as $other) {
                $violations[] = "{$file->getRelativePathname()} of {$package} uses {$other}";
            }
        }
    }

    expect($violations)->toBe([]);
});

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
