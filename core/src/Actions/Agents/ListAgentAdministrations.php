<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Agents\GrantedAdministrations;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;

/**
 * For an agent that a person gave several administrations at once: their numbers and names, so it can say in which one
 * a tool acts (ADR-0021). Anybody else only hears the current one.
 *
 * @implements Action<NoInput, AgentAdministrations>
 */
#[Operation('administrations.list', Permission::Read, scope: Scope::Administration)]
final readonly class ListAgentAdministrations implements Action
{
    public function __construct(private GrantedAdministrations $granted) {}

    protected function handle(NoInput $input, Changes $changes): AgentAdministrations
    {
        [$current, $administrations] = $this->granted->ofCurrent();
        $changes->of('administration', $current);

        return new AgentAdministrations($administrations);
    }
}
