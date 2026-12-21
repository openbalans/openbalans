<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Passkeys\PasskeysServiceProvider;
use Openbalans\Core\CoreServiceProvider;
use Tests\Fixtures\DeferredProvider;

use function Pest\Laravel\get;

// Extensions are symlinked into vendor, so the real path tells where a provider comes from.
$origins = [
    'core/',
    'vendor/laravel/framework/',
    'vendor/nesbot/carbon/',
    'vendor/nunomaduro/collision/',
    'vendor/nunomaduro/termwind/',
    'vendor/pestphp/pest-plugin-laravel/',
];
$isForeign = fn (string $path): bool => ! Str::startsWith($path, array_map(base_path(...), $origins));

$foreignProviders = fn (): array => array_values(array_filter(
    array_unique([...array_keys(app()->getLoadedProviders()), ...array_values(app()->getDeferredServices())]),
    fn (string $provider): bool => $isForeign((string) new ReflectionClass($provider)->getFileName()),
));

it('starts without any extension (ARC-5)', function () use ($foreignProviders): void {
    expect(array_keys(app()->getLoadedProviders()))
        ->toContain(CoreServiceProvider::class)
        ->and($foreignProviders())->toBe([]);

    get('/up')->assertNoContent();
});

it('reports a provider from outside the core (ARC-5)', function () use ($foreignProviders): void {
    $provider = new class(app()) extends ServiceProvider {};
    app()->register($provider);

    expect($foreignProviders())->toBe([$provider::class]);
});

it('reports a deferred provider from outside the core (ARC-5)', function () use ($foreignProviders): void {
    app()->addDeferredServices(['fixture' => DeferredProvider::class]);

    expect($foreignProviders())->toBe([DeferredProvider::class]);
});

it('reports a provider from a vendor package that is not listed (ARC-5)', function () use ($isForeign): void {
    expect($isForeign(base_path('vendor/acme/extension/src/Provider.php')))->toBeTrue()
        ->and($isForeign(base_path('vendor/laravel/framework/src/Provider.php')))->toBeFalse();
});

it('keeps the routes of laravel/passkeys closed when an application discovers that package (ARC-2, SEC-5)', function (): void {
    app()->register(PasskeysServiceProvider::class);
    $actions = array_map(fn (Route $route): string => $route->getActionName(), iterator_to_array(RouteFacade::getRoutes(), false));

    expect(preg_grep('/^Laravel\\\\Passkeys/', $actions))->toBe([]);
});
