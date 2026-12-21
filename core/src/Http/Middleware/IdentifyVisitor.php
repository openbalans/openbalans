<?php

declare(strict_types=1);

namespace Openbalans\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Openbalans\Core\Http\SignInSession;
use Openbalans\Core\Models\SignIn;
use Openbalans\Core\SignIns\SignIns;
use Openbalans\Core\SignIns\Visitor;
use Symfony\Component\HttpFoundation\Response;

/** Asks for every web request whether the sign-in still works, so revoking and blocking work at once. */
final readonly class IdentifyVisitor
{
    public function __construct(private SignInSession $session, private SignIns $signIns, private Visitor $visitor) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->session->token();
        $signIn = $token === null ? null : $this->signIns->see($token);

        if ($token !== null && ! $signIn instanceof SignIn) {
            $this->session->end();
        }

        $this->visitor->arrive($request->ip(), $request->userAgent(), $signIn);

        return $next($request);
    }
}
