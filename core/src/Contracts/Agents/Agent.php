<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Agents;

use Closure;

/** The agent of one call, as AgentGate let it in. */
final readonly class Agent
{
    /**
     * @param  int  $administration  where it acts
     * @param  string  $label  that its person gave it
     * @param  Closure(): list<Tool>  $tools
     */
    public function __construct(public int $administration, public string $label, private Closure $tools) {}

    /**
     * The actions it may call now, by name. Asked again on every call, because it reads the permissions; the runner
     * still decides each action.
     *
     * @return list<Tool>
     */
    public function tools(): array
    {
        return ($this->tools)();
    }
}
