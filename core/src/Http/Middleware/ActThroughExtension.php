<?php

declare(strict_types=1);

namespace Openbalans\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Openbalans\Core\Extensions\Extensions;
use Openbalans\Core\Extensions\Installed;
use Openbalans\Core\Trace;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Around every route of an extension: not there while it is off, read for every request, and every action in it acts
 * through the extension, so it gets no more than it may (ADR-0017).
 */
final readonly class ActThroughExtension
{
    public function __construct(private Extensions $extensions, private Trace $trace) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string $package): Response
    {
        if (! $this->extensions->find($package) instanceof Installed || ! $this->extensions->isOn($package)) {
            throw new NotFoundHttpException;
        }

        [$requester, $correlationId, $onBehalfOf, $entryPoint] = $this->trace->snapshot();
        $this->trace->set($requester, $correlationId, $onBehalfOf, $entryPoint, $package);

        return $next($request);
    }
}
