<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Extensions\Installed;
use Openbalans\Core\Members\Access;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\Models\Membership;

/**
 * Gives the agent of the person who asks access to one of their administrations, through one extension: reading, and
 * only from an owner also proposing (MCP-2). Posting waits for an action that submits for posting (ADR-0006). Changing permissions, so confirmed and freshly signed in (MCP-3, SEC-3).
 *
 * @implements Action<ConnectAgentInput, ConnectedAgent>
 */
#[Operation('agents.connect', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class ConnectAgent implements Action
{
    public function __construct(private Access $access, private AgentConnections $connections, private CurrentUser $user) {}

    protected function handle(ConnectAgentInput $input, Changes $changes): ConnectedAgent
    {
        $user = $this->user->id();

        if (! Installed::isPackage($input->extension)) {
            throw new Refused(Refused::INVALID_INPUT, ['extension' => 'invalid']);
        }

        // Looks before it locks, so a stranger never makes the members of an administration wait.
        if (! $this->access->find($input->administration, $user) instanceof Membership) {
            throw new Refused(Refused::NOT_FOUND);
        }

        $membership = $this->access->lock($input->administration, $user);

        if (! $membership instanceof Membership || ! $membership->isActive()) {
            throw new Refused(Refused::NOT_FOUND);
        }

        if ($input->propose && $membership->role !== Role::Owner) {
            throw new Refused(AgentRefusal::OWNER_ONLY);
        }

        [$connection, $token] = $this->connections->create($user, $input->administration, $input->label, $input->extension, $input->propose);
        $permissions = array_map(fn (Permission $permission): string => $permission->value, AgentConnections::permissions($connection));
        $changes->of('agent_connection', $connection->id)
            ->changed('administration', null, $input->administration)->changed('label', null, $input->label)
            ->changed('extension', null, $input->extension)->changed('permissions', null, implode(',', $permissions));

        return new ConnectedAgent($connection->id, $input->administration, $input->label, $input->extension, $permissions, $token);
    }
}
