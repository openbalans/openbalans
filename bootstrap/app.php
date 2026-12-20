<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Openbalans\Contracts\Actions\OutcomeUnknown;
use Openbalans\Platform\Http\Middleware\IdentifyVisitor;
use Openbalans\Platform\Http\Middleware\RequireCsrfToken;
use Openbalans\Platform\Http\Middleware\RequireHttps;
use Openbalans\Platform\Http\Middleware\SecurityHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First, so error pages from every later step get the headers too.
        $middleware->prepend(SecurityHeaders::class);
        // Not the host name, which links and redirects use. Which proxies: TRUSTED_PROXIES.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);
        $middleware->web(
            append: [IdentifyVisitor::class],
            prepend: [RequireHttps::class],
            replace: [PreventRequestForgery::class => RequireCsrfToken::class],
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The work may have been done, so a job must not do it again (QUE-1).
        $exceptions->dontRetry(OutcomeUnknown::class);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
