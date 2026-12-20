<?php

declare(strict_types=1);

namespace Openbalans\Platform\Http\Middleware;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Openbalans\Platform\Installation\AppUrl;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Otherwise passwords and sessions would be readable on the network. Before the session, so no cookie is sent either. */
final readonly class RequireHttps
{
    public function __construct(private Application $app, private AppUrl $appUrl) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        // The host name of a request can be made up, so APP_URL has to agree.
        $isOwnComputer = $this->appUrl->isOwnComputer() && AppUrl::isOwn($request->getHost());

        if ($this->app->environment('production') && ! $request->isSecure() && ! $isOwnComputer) {
            throw new AccessDeniedHttpException(__('This only works over HTTPS.'));
        }

        return $next($request);
    }
}
