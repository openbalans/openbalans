<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\CurrentUser;

/**
 * The agents of the person who asks that still work, in all their administrations.
 *
 * @implements Action<NoInput, AgentList>
 */
#[Operation('agents.list', Permission::Read, scope: Scope::Account)]
final readonly class ListAgents implements Action
{
    public function __construct(private AgentConnections $connections, private CurrentUser $user) {}

    protected function handle(NoInput $input, Changes $changes): AgentList
    {
        $changes->of('user', $this->user->id());

        return new AgentList($this->connections->describe($this->connections->of($this->user->id())));
    }
}
