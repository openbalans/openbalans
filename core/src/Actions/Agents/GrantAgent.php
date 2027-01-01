<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Actions\Administrations\ListMyAdministrations;
use Openbalans\Core\Actions\Administrations\MyAdministration;
use Openbalans\Core\Actions\Extensions\AdministrationChoice;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Agents\OAuth\AgentGrants;
use Openbalans\Core\Agents\OAuth\OAuthClients;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\CurrentUser;

/**
 * What a person grants an OAuth client at once: one agent connection per chosen administration, all or none, each with
 * the rules of agents.connect (ADR-0018, ADR-0021). Proposing only where the person is an owner, reading elsewhere (MCP-2).
 * Changing permissions, so confirmed and freshly signed in (MCP-3, SEC-3).
 *
 * @implements Action<GrantAgentInput, GrantedAgent>
 */
#[Operation('agents.grant', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Account)]
final readonly class GrantAgent implements Action
{
    public function __construct(private AgentGrants $grants, private AgentConnections $connections, private OAuthClients $clients, private CurrentUser $user, private Runner $runner) {}

    protected function handle(GrantAgentInput $input, Changes $changes): GrantedAgent
    {
        $user = $this->user->id();
        $administrations = array_values(array_unique(array_map(fn (AdministrationChoice $choice): int => $choice->administration, $input->administrations)));

        if ($administrations === []) {
            throw new Refused(Refused::INVALID_INPUT, ['administrations' => 'required']);
        }

        if (! $this->clients->exists($input->client)) {
            throw new Refused(Refused::INVALID_INPUT, ['client' => 'invalid']);
        }

        $grant = $this->grants->create($user, $input->client, $input->extension, $input->label);
        $owned = array_map(fn (MyAdministration $books): int => $books->administration, array_filter(
            $this->runner->run(ListMyAdministrations::class, [])->administrations, fn (MyAdministration $books): bool => $books->role === Role::Owner,
        ));
        // Proposing nowhere is a choice that the person did not see.
        if ($input->propose && array_intersect($administrations, $owned) === []) {
            throw new Refused(AgentRefusal::OWNER_ONLY);
        }

        [$proposing, $connections] = [[], []];

        foreach ($administrations as $administration) {
            // The connection checks again, under the lock of the membership; its token is dropped within this transaction.
            $propose = $input->propose && in_array($administration, $owned, true);
            $connection = $this->runner->run(ConnectAgent::class, ['administration' => $administration, 'label' => $input->label, 'extension' => $input->extension, 'propose' => $propose])->id;
            $this->connections->attach($connection, $grant->id);
            $proposing = $propose ? [...$proposing, $administration] : $proposing;
            $connections[] = $connection;
        }

        $changes->of('agent_grant', $grant->id)->changed('client', null, $input->client)->changed('label', null, $input->label)->changed('extension', null, $input->extension)
            ->changed('administrations', null, implode(',', $administrations))->changed('proposing_in', null, implode(',', $proposing))->changed('connections', null, implode(',', $connections));

        return new GrantedAgent($grant->id, $input->label, $input->extension, $administrations, $proposing);
    }
}
