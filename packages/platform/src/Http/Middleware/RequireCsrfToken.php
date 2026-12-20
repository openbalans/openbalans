<?php

declare(strict_types=1);

namespace Openbalans\Platform\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

final class RequireCsrfToken extends PreventRequestForgery
{
    /** Our scripts read the token from the page, so it needs no cookie that scripts can read. */
    protected $addHttpCookie = false;

    /** Laravel skips the token for Sec-Fetch-Site: same-origin, which a form injected into our own page also sends. */
    protected function hasValidOrigin($request): bool
    {
        return false;
    }
}
