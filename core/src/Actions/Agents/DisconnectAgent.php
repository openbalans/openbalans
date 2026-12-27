<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\CurrentUser;

/**
 * Revokes an agent of the person who asks, from its next call on. Without a fresh sign-in, because it only takes away.
 *
 * @implements Action<DisconnectAgentInput, DisconnectedAgent>
 */
#[Operation('agents.disconnect', Permission::Manage, scope: Scope::Account)]
final readonly class DisconnectAgent implements Action
{
    public function __construct(private AgentConnections $connections, private CurrentUser $user) {}

    protected function handle(DisconnectAgentInput $input, Changes $changes): DisconnectedAgent
    {
        $connection = $this->connections->lockOwn($this->user->id(), $input->agent);
        $changes->of('agent_connection', $connection->id)->changed('is_revoked', false, true);
        $this->connections->revoke($connection);

        return new DisconnectedAgent($connection->id);
    }
}
