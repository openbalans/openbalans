<?php

declare(strict_types=1);

namespace Openbalans\Core\Extensions;

use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Openbalans\Core\CoreServiceProvider;
use Openbalans\Core\Http\Middleware\ActThroughExtension;
use Openbalans\Core\Http\Middleware\IdentifyVisitor;

/**
 * The Laravel wiring of extensions, which they never do themselves. Migrations and routes of every installed extension,
 * so a process that sees another set of enabled ones, or cached routes, stays right: ActThroughExtension decides per
 * request. Views and translations of enabled ones only, as they were when this process started.
 */
final class ExtensionServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $extensions = $this->app->make(Extensions::class);
        $routesAreCached = $this->app instanceof CachesRoutes && $this->app->routesAreCached();

        foreach ($extensions->installed() as $extension) {
            $this->loadMigrationsFrom(array_filter([$extension->path.'/database/migrations'], is_dir(...)));

            if (! $routesAreCached) {
                $this->loadRoutes($extension);
            }
        }

        foreach ($this->enabled($extensions) as $extension) {
            $this->loadResources($extension);
        }
    }

    /**
     * Below an address of its own, so it cannot take the place of a page of the core, and behind the gate. Those in
     * routes/api.php have no session, cookie or CSRF token, for clients such as agents (ADR-0018); all others are in "web".
     * A route that gets out of its address or group, or into a session, is not registered, whatever its file did.
     */
    private function loadRoutes(Installed $extension): void
    {
        $router = $this->app->make(Router::class);
        $prefix = 'extensions/'.$extension->id();
        $through = ActThroughExtension::class.':'.$extension->package;
        $middleware = fn (Route $route): array => array_filter($router->gatherRouteMiddleware($route), is_string(...));
        $refused = [];

        foreach ((array) glob($extension->path.'/routes/*.php') as $routes) {
            $isStateless = basename((string) $routes) === 'api.php';
            $gate = [$isStateless ? CoreServiceProvider::STATELESS : 'web', $through];
            $loaded = $router->getRoutes()->getRoutes();
            $router->middleware($gate)->prefix($prefix)->group((string) $routes);
            $required = $middleware(new Route(['GET'], $prefix, fn (): null => null)->middleware($gate));
            $added = array_filter($router->getRoutes()->getRoutes(), fn (Route $route): bool => ! in_array($route, $loaded, true));
            $refused = [...$refused, ...array_filter($added, fn (Route $route): bool => ! str_starts_with($route->uri(), $prefix.'/') && $route->uri() !== $prefix
                || array_diff($required, $middleware($route)) !== []
                || $isStateless && array_any($middleware($route), $this->isStateful(...)))];
        }

        if ($refused !== []) {
            report(new LogicException("{$extension->package} has routes outside its address or gate, which are not registered: ".implode(', ', array_map(fn (Route $route): string => $route->uri(), $refused)).'.'));
            $routes = new RouteCollection;
            array_map($routes->add(...), array_filter($router->getRoutes()->getRoutes(), fn (Route $route): bool => ! in_array($route, $refused, true)));
            $router->setRoutes($routes);
        }
    }

    /** Without a session, a route can neither read a sign-in nor be reached with the cookie of a browser, which CSRF would have to stop. */
    private function isStateful(string $middleware): bool
    {
        $class = explode(':', $middleware, 2)[0];

        return array_any([StartSession::class, EncryptCookies::class, AddQueuedCookiesToResponse::class, IdentifyVisitor::class], fn (string $stateful): bool => is_a($class, $stateful, true));
    }

    /** @return list<Installed> */
    private function enabled(Extensions $extensions): array
    {
        try {
            return $extensions->enabled();
        } catch (QueryException $exception) {
            // Before the first migration, the core starts without extensions (ARC-5).
            return $this->isMissingTable($exception) ? [] : throw $exception;
        }
    }

    /** SQLite has no code of its own for it. */
    private function isMissingTable(QueryException $exception): bool
    {
        return in_array($exception->getCode(), ['42P01', '42S02'], true) || str_contains($exception->getMessage(), 'no such table');
    }

    private function loadResources(Installed $extension): void
    {
        if (is_dir($views = $extension->path.'/resources/views')) {
            $this->loadViewsFrom($views, $extension->id());
        }

        if (is_dir($translations = $extension->path.'/lang')) {
            $this->loadTranslationsFrom($translations, $extension->id());
        }
    }
}
