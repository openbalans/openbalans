<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents;

use Closure;
use LogicException;
use Openbalans\Core\Actions\Agents\AgentRefusal;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Agents\OAuth\AgentGrants;
use Openbalans\Core\Agents\OAuth\AgentResources;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Contracts\Agents\Agent;
use Openbalans\Core\Contracts\Agents\AgentGate;
use Openbalans\Core\Contracts\Agents\Tool;
use Openbalans\Core\Models\AgentConnection;
use Openbalans\Core\Models\AgentGrant;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\Brakes;
use Openbalans\Core\SignIns\Limit;
use Openbalans\Core\Trace;
use Openbalans\Core\Transaction;
use SensitiveParameter;

/** Lets the agent of a token in, through the extension of the current route only (ADR-0018, ADR-0021). */
final readonly class AgentEntrance implements AgentGate
{
    public function __construct(
        private AgentConnections $connections,
        private AgentGrants $grants,
        private AgentTools $tools,
        private AgentResources $resources,
        private Brakes $brakes,
        private Entrance $entrance,
        private Trace $trace,
    ) {}

    public function enter(#[SensitiveParameter] string $token, Closure $callback): mixed
    {
        $extension = $this->trace->extension() ?? throw new LogicException('Only a route of an extension lets an agent in.');
        // Committed before the work, so a failure counts also when the callback fails.
        $admitted = Transaction::run(fn (): array|string => $this->admit($token, $extension));

        if (is_string($admitted)) {
            throw new Refused($admitted);
        }

        [$label, $connections] = $admitted;
        $agents = [];

        foreach ($connections as $connection) {
            $agent = AgentConnections::requester($connection);
            $agents[$connection->administration_id] = new Requester($agent->kind, $agent->id, $agent->onBehalfOf, $extension);
        }

        $first = array_key_first($agents);
        $isAcross = count($agents) > 1;
        $tools = fn (): array => $isAcross ? $this->tools->across($agents) : $this->tools->for($agents[$first], $first);
        $find = fn (string $name): ?Tool => $isAcross ? $this->tools->named($name) : array_find($tools(), fn (Tool $tool): bool => $tool->name === $name);
        $run = fn (Tool $tool, array $arguments): Output => $this->run($agents, $isAcross, $tool, $arguments);

        return $this->entrance->enter(EntryPoint::Mcp, $agents[$first], $first, fn (): mixed => $callback(new Agent($first, $label, $tools, $find, $run, array_keys($agents))));
    }

    public function resourceMetadata(): string
    {
        return $this->resources->metadata($this->trace->extension() ?? throw new LogicException('Only a route of an extension has a resource.'));
    }

    /**
     * An administration outside the agent's is not found, as one that does not exist (DATA-1).
     *
     * @param  array<int, Requester>  $agents
     * @param  array<mixed>  $arguments
     */
    private function run(array $agents, bool $isAcross, Tool $tool, array $arguments): Output
    {
        $administration = $arguments[Agent::ADMINISTRATION] ?? null;
        unset($arguments[Agent::ADMINISTRATION]);

        if ($administration === null && $isAcross && $tool->name !== Agent::ADMINISTRATIONS_TOOL) {
            throw new Refused(Refused::INVALID_INPUT, [Agent::ADMINISTRATION => 'required']);
        }

        $administration ??= array_key_first($agents);

        if (! is_int($administration)) {
            throw new Refused(Refused::INVALID_INPUT, [Agent::ADMINISTRATION => 'invalid']);
        }

        if (! isset($agents[$administration])) {
            throw new Refused(Refused::NOT_FOUND);
        }

        /** @var class-string<Action<Input, Output>> $action */
        $action = $tool->action;

        return $this->entrance->enter(EntryPoint::Mcp, $agents[$administration], $administration, fn (): Output => app(Runner::class)->run($action, $arguments));
    }

    /**
     * A valid token passes without the brake of its address, so a stranger who guesses from the same address cannot stop a
     * working agent. Only unknown tokens count there, and are refused once the address has too many (ADR-0010). A valid
     * one has a brake of its own on how often it calls (ADR-0019).
     *
     * @return array{string, non-empty-list<AgentConnection>}|string
     */
    private function admit(#[SensitiveParameter] string $token, string $extension): array|string
    {
        $connection = $this->connections->find($token, $extension);
        $admitted = $connection instanceof AgentConnection && User::mayAct($connection->user_id) ? [$connection->label, [$connection]] : $this->ofGrant($token, $extension);

        if ($admitted !== null) {
            return $this->call($admitted);
        }

        $limit = Limit::agent();
        $brake = $this->brakes->lockIp($limit);

        if ($this->brakes->secondsToWait($limit, $brake) > 0) {
            return AgentRefusal::TOO_MANY_TRIES;
        }

        $this->brakes->countFailure($limit, $brake);

        return AgentRefusal::UNKNOWN_AGENT;
    }

    /**
     * Only the connections that still hold: a membership that ended, or an owner who is one no longer, drops out (ADR-0021).
     *
     * @return array{string, non-empty-list<AgentConnection>}|null
     */
    private function ofGrant(#[SensitiveParameter] string $token, string $extension): ?array
    {
        $grant = $this->grants->find($token, $extension);
        $connections = $grant instanceof AgentGrant ? $this->connections->holding($this->connections->ofGrant($grant->id)) : [];

        return $grant instanceof AgentGrant && $connections !== [] ? [$grant->label, $connections] : null;
    }

    /**
     * @param  array{string, non-empty-list<AgentConnection>}  $admitted
     * @return array{string, non-empty-list<AgentConnection>}|string
     */
    private function call(array $admitted): array|string
    {
        // By its first connection, which no other token shares.
        $connection = $admitted[1][0];
        $limit = Limit::agentCalls();
        $brake = $this->brakes->lockAgent($connection->id, $limit);

        if ($this->brakes->secondsToWait($limit, $brake) > 0) {
            return AgentRefusal::TOO_MANY_TRIES;
        }

        // Here every call counts, not only a failure.
        $this->brakes->countFailure($limit, $brake);
        $this->connections->touch($connection);

        return $admitted;
    }
}
