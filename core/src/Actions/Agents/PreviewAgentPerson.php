<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Actions\Administrations\Person;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\Members;

/**
 * For the commands that connect an agent until its screen exists: whose account an address is, and its agents. Without
 * an installation right, so only the system can run it.
 *
 * @implements Action<PreviewAgentPersonInput, AgentPerson>
 */
#[Operation('agents.preview_person', Permission::Read, scope: Scope::Installation)]
final readonly class PreviewAgentPerson implements Action
{
    public function __construct(private Members $members, private AgentConnections $connections) {}

    protected function handle(PreviewAgentPersonInput $input, Changes $changes): AgentPerson
    {
        $user = $this->members->account($input->email);
        $changes->of('user', $user->id);

        return new AgentPerson(new Person($user->id, $user->name), $this->connections->describe($this->connections->of($user->id)));
    }
}
