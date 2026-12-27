<?php

declare(strict_types=1);

namespace Openbalans\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Openbalans\Core\SignIns\Visitor;
use Symfony\Component\HttpFoundation\Response;

/** For requests without a session: the IP address and device for brakes and logs, never a sign-in (ADR-0018). */
final readonly class IdentifyClient
{
    public function __construct(private Visitor $visitor) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $this->visitor->arrive($request->ip(), $request->userAgent());

        return $next($request);
    }
}
