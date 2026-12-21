<?php

declare(strict_types=1);

namespace Openbalans\Core\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

final class RequireCsrfToken extends PreventRequestForgery
{
    /** Our scripts read the token from the page, so it needs no cookie that scripts can read. */
    protected $addHttpCookie = false;

    /** An application can make exceptions for its own routes, not for ours. */
    protected function inExceptArray($request): bool
    {
        $action = $request->route()?->getActionName() ?? '';

        return ! str_starts_with($action, 'Openbalans\\') && parent::inExceptArray($request);
    }

    /** Laravel skips the token for Sec-Fetch-Site: same-origin, which a form injected into our own page also sends. */
    protected function hasValidOrigin($request): bool
    {
        return false;
    }
}
