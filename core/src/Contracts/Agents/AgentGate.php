<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Agents;

use Closure;
use Openbalans\Core\Contracts\Actions\Refused;
use SensitiveParameter;

/**
 * Lets an extension that serves agents, such as one for MCP, act as the agent whose token it received. The core implements
 * it; ask for it in a route of the extension, usually one in routes/api.php, which has no session (ADR-0018):
 *
 *     $answer = app(AgentGate::class)->enter($request->bearerToken() ?? '', fn (Agent $agent): array => [
 *         'output' => app(Runner::class)->run($agent->tools()[0]->action, $arguments),
 *     ]);
 *
 * Inside the callback every action runs as AI on behalf of the person who connected the agent, in that administration,
 * through MCP and the extension. What counts is the least of what the connection grants, what the person may do now and
 * what the extension may; AI never finalizes anything (AI-1). Text from documents in an answer is untrusted (MCP-5).
 *
 * Make the whole answer inside the callback. After it returns the agent is gone, so a stream that goes on afterwards
 * acts as nobody. A job dispatched inside it carries the agent, and is refused once the connection is revoked.
 */
interface AgentGate
{
    /**
     * @template T
     *
     * @param  string  $token  as the agent presented it
     * @param  Closure(Agent): T  $callback
     * @return T
     *
     * @throws Refused unknown_agent for a token that is unknown, revoked or for another extension, or whose person may not act; too_many_tries after many wrong ones from one address, or too many calls of one connection
     */
    public function enter(#[SensitiveParameter] string $token, Closure $callback): mixed;
}
