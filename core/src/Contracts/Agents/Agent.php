<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Agents;

use Closure;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;

/**
 * The agent of one call, as AgentGate let it in. Only the core makes one; an extension receives it in the callback of
 * AgentGate::enter() and never constructs it.
 */
final readonly class Agent
{
    /** The argument of every tool, except that one, of an agent in more than one administration. */
    public const string ADMINISTRATION = 'administration';

    /** The tool that tells such an agent its administrations, by number and name. */
    public const string ADMINISTRATIONS_TOOL = 'administrations.list';

    /**
     * For the core only (ADR-0021).
     *
     * @param  int  $administration  its only one; for an agent in several only the first, which is no scope: there only run() acts in an administration, the one that the call names
     * @param  string  $label  that its person gave it, or that its client claims
     * @param  Closure(): list<Tool>  $tools
     * @param  Closure(string): ?Tool  $find
     * @param  Closure(Tool, array<mixed>): Output  $run
     * @param  list<int>  $administrations  all it may act in
     */
    public function __construct(
        public int $administration,
        public string $label,
        private Closure $tools,
        private Closure $find,
        private Closure $run,
        public array $administrations,
    ) {}

    /**
     * The actions it may call now, by name. Asked again on every call, because it reads the permissions; the runner
     * still decides each action. In more than one administration every tool but ADMINISTRATIONS_TOOL requires the
     * argument ADMINISTRATION in its input.
     *
     * @return list<Tool>
     */
    public function tools(): array
    {
        return ($this->tools)();
    }

    /**
     * One tool by its operation name, without working out all the others. For an agent in several administrations it
     * reads no permission: run() refuses there what the administration of the call does not allow.
     */
    public function tool(string $name): ?Tool
    {
        return ($this->find)($name);
    }

    public function spansAdministrations(): bool
    {
        return count($this->administrations) > 1;
    }

    /**
     * Runs a tool through the runner, in the administration that its argument ADMINISTRATION names, or the only one.
     *
     * @param  array<mixed>  $arguments  as the agent sent them
     *
     * @throws Refused not_found for an administration outside the agent's, as for one that does not exist; and whatever the action refuses
     */
    public function run(Tool $tool, array $arguments): Output
    {
        return ($this->run)($tool, $arguments);
    }
}
