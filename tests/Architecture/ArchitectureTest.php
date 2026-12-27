<?php

declare(strict_types=1);

use Openbalans\Core\CoreServiceProvider;
use Openbalans\Core\SignIns\PasskeyAnswer;
use Openbalans\Core\SignIns\PasskeyCheck;
use Openbalans\Core\SignIns\Totp;
use Symfony\Component\Finder\Finder;

$root = dirname(__DIR__, 2);
$parts = array_map(fn (string $path): string => 'Openbalans\\Core\\'.basename($path, '.php'), (array) glob($root.'/core/src/*'));

// What the other parts of the core may not know. The service provider starts everything, so it is left out.
$closed = [
    'Openbalans\Core\Contracts' => array_values(array_diff($parts, ['Openbalans\Core\Contracts'])),
    'Openbalans\Core\Ui' => array_values(array_diff($parts, ['Openbalans\Core\Ui'])),
    'Openbalans\Core\Ledger' => ['Openbalans\Core\Ui'],
    ...array_fill_keys(
        array_values(array_diff($parts, ['Openbalans\Core\Contracts', 'Openbalans\Core\Ui', 'Openbalans\Core\Ledger', CoreServiceProvider::class])),
        ['Openbalans\Core\Ledger'],
    ),
];

foreach ($closed as $part => $forbidden) {
    arch("{$part} only depends on what it may know (ADR-0015)")->expect($part)->not->toUse($forbidden);
}

arch('the core uses strict types')->expect('Openbalans\Core')->toUseStrictTypes();
arch('the core has no debugging or environment calls')->expect('Openbalans\Core')->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'env']);

// The namespaces of the extensions in this repository, from their composer.json.
$extensions = array_merge(...array_map(
    fn (string $composer): array => array_map(fn (string $namespace): string => rtrim($namespace, '\\'), array_keys(json_decode((string) file_get_contents($composer), true)['autoload']['psr-4'] ?? [])),
    (array) glob($root.'/extensions/*/composer.json'),
));

foreach ($extensions as $extension) {
    arch("{$extension} uses strict types")->expect($extension)->toUseStrictTypes();
    arch("{$extension} has no debugging or environment calls")->expect($extension)->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'env']);
}

it('finds the namespaces of the extensions', function () use ($extensions): void {
    expect($extensions)->toContain('Openbalans\Mcp');
});

it('has no code in the application around the core (ADR-0015)', function () use ($root): void {
    expect(array_filter(['app', 'lang', 'packages', 'resources', 'routes'], fn (string $directory): bool => file_exists("{$root}/{$directory}")))->toBe([]);
});

arch('only one class of our own uses google2fa (ADR-0010)')->expect('PragmaRX\Google2FA')->toOnlyBeUsedIn(Totp::class);
arch('only one class of our own uses laravel/passkeys (ADR-0011)')->expect('Laravel\Passkeys')->toOnlyBeUsedIn(PasskeyCheck::class);
arch('only these know webauthn-lib (ADR-0011)')->expect('Webauthn')->toOnlyBeUsedIn([PasskeyAnswer::class, PasskeyCheck::class]);
arch('only the MCP extension uses laravel/mcp (ADR-0019)')->expect('Laravel\Mcp')->toOnlyBeUsedIn('Openbalans\Mcp');

// The rules above read classes only.
it('has components that know no screens (ADR-0015)', function () use ($root): void {
    $violations = [];

    foreach (Finder::create()->files()->name('*.blade.php')->in($root.'/core/resources/views/components') as $file) {
        preg_match_all('/openbalans::(?!alert\.|assets\b)[\w.-]+/', $file->getContents(), $matches);
        array_push($violations, ...$matches[0]);
    }

    expect($violations)->toBe([]);
});

// Extensions are not autoloaded by the core, so their source is read directly.
it('keeps extensions away from everything but contracts and ui (ARC-1, DS-1)', function (): void {
    $files = Finder::create()->files()->name('*.php')->exclude('vendor')->in(dirname(__DIR__, 2).'/extensions');
    $violations = [];

    foreach ($files as $file) {
        if (preg_match('/Openbalans\\\\+Core\b(?!\\\\+(Contracts|Ui)\b)|Core\\\\+Contracts\\\\+Money\\\\+(Input|RefusesSerialization)\b/', $file->getContents()) === 1) {
            $violations[] = $file->getRelativePathname();
        }
    }

    expect($violations)->toBe([]);
});
