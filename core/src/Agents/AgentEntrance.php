<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents;

use Closure;
use LogicException;
use Openbalans\Core\Actions\Agents\AgentRefusal;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Agents\Agent;
use Openbalans\Core\Contracts\Agents\AgentGate;
use Openbalans\Core\Models\AgentConnection;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\Brakes;
use Openbalans\Core\SignIns\Limit;
use Openbalans\Core\Trace;
use Openbalans\Core\Transaction;
use SensitiveParameter;

/** Lets the agent of a token in, through the extension of the current route only (ADR-0018). */
final readonly class AgentEntrance implements AgentGate
{
    public function __construct(private AgentConnections $connections, private AgentTools $tools, private Brakes $brakes, private Entrance $entrance, private Trace $trace) {}

    public function enter(#[SensitiveParameter] string $token, Closure $callback): mixed
    {
        $extension = $this->trace->extension() ?? throw new LogicException('Only a route of an extension lets an agent in.');
        // Committed before the work, so a failure counts also when the callback fails.
        $connection = Transaction::run(fn (): AgentConnection|string => $this->admit($token, $extension));

        if (is_string($connection)) {
            throw new Refused($connection);
        }

        $agent = AgentConnections::requester($connection);
        $agent = new Requester($agent->kind, $agent->id, $agent->onBehalfOf, $extension);
        $administration = $connection->administration_id;

        return $this->entrance->enter(EntryPoint::Mcp, $agent, $administration, fn (): mixed => $callback(
            new Agent($administration, $connection->label, fn (): array => $this->tools->for($agent, $administration)),
        ));
    }

    /**
     * A valid token passes without the brake of its address, so a stranger who guesses from the same address cannot stop a
     * working agent. Only unknown tokens count there, and are refused once the address has too many (ADR-0010). A valid
     * one has a brake of its own on how often it calls (ADR-0019).
     */
    private function admit(#[SensitiveParameter] string $token, string $extension): AgentConnection|string
    {
        $connection = $this->connections->find($token, $extension);

        if ($connection instanceof AgentConnection && User::mayAct($connection->user_id)) {
            return $this->call($connection);
        }

        $limit = Limit::agent();
        $brake = $this->brakes->lockIp($limit);

        if ($this->brakes->secondsToWait($limit, $brake) > 0) {
            return AgentRefusal::TOO_MANY_TRIES;
        }

        $this->brakes->countFailure($limit, $brake);

        return AgentRefusal::UNKNOWN_AGENT;
    }

    private function call(AgentConnection $connection): AgentConnection|string
    {
        $limit = Limit::agentCalls();
        $brake = $this->brakes->lockAgent($connection->id, $limit);

        if ($this->brakes->secondsToWait($limit, $brake) > 0) {
            return AgentRefusal::TOO_MANY_TRIES;
        }

        // Here every call counts, not only a failure.
        $this->brakes->countFailure($limit, $brake);
        $this->connections->touch($connection);

        return $connection;
    }
}
