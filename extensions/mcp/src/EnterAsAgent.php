<?php

declare(strict_types=1);

namespace Openbalans\Mcp;

use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Agents\Agent;
use Openbalans\Core\Contracts\Agents\AgentGate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the agent of the bearer token in, and makes the whole answer inside the gate, so nothing acts after it closes. A
 * token that does not get in is told where to sign in with OAuth (RFC 9728), and nothing more; a connection that calls
 * too often only its status.
 */
final readonly class EnterAsAgent
{
    public function __construct(private AgentGate $gate, private Container $container) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            return $this->gate->enter((string) $request->bearerToken(), function (Agent $agent) use ($request, $next): Response {
                $this->container->instance(Agent::class, $agent);

                try {
                    return $next($request);
                } finally {
                    $this->container->forgetInstance(Agent::class);
                }
            });
        } catch (Refused $refused) {
            return $refused->refusal === 'too_many_tries'
                ? new IlluminateResponse('', 429)
                : new IlluminateResponse('', 401, ['WWW-Authenticate' => 'Bearer resource_metadata="'.$this->gate->resourceMetadata().'"']);
        }
    }
}
