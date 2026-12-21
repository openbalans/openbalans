<?php

declare(strict_types=1);

namespace Openbalans\Core\Http\Middleware;

use Closure;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

final readonly class SecurityHeaders
{
    public function __construct(private Vite $vite, private Repository $config) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $hstsMaxAge = $this->hstsMaxAge();
        $nonce = $this->vite->useCspNonce();
        $response = $next($request);

        // Next to a policy that is already there, such as sandbox for a download: the browser enforces both.
        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'none'",
            "script-src 'nonce-{$nonce}'",
            "style-src 'nonce-{$nonce}'",
            "img-src 'self'",
            "font-src 'self'",
            "connect-src 'self'",
            "form-action 'self'",
            "base-uri 'none'",
            "frame-ancestors 'none'",
            "object-src 'none'",
        ]), replace: false);
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');

        // Not for subdomains: whoever hosts this decides about those.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', "max-age={$hstsMaxAge}");
        }

        return $response;
    }

    private function hstsMaxAge(): int
    {
        $value = $this->config->get('openbalans.hsts_max_age');
        $seconds = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $seconds === false ? throw new InvalidArgumentException('HSTS_MAX_AGE must be a whole number of seconds, 0 or more.') : $seconds;
    }
}
