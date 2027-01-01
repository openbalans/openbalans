<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents;

use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Contracts\Agents\Agent;
use Openbalans\Core\Contracts\Agents\Tool;
use Openbalans\Core\Extensions\ExtensionPermissions;
use Openbalans\Core\Runner\Definition;
use Openbalans\Core\Runner\Permissions;
use Openbalans\Core\Runner\PlainData;

/** The actions that an agent may call now, with a description and the shape of their input (MCP-1). The runner still decides every call. */
final readonly class AgentTools
{
    /** @param  list<class-string>  $actions */
    public function __construct(private array $actions) {}

    /** @return list<class-string> */
    public function actions(): array
    {
        return $this->actions;
    }

    /**
     * The names of the operations of these actions. The runner refuses every other one to an agent, so the list is more
     * than a menu (MCP-6).
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(fn (string $action): string => Definition::of($action)->operation->name, $this->actions);
    }

    /**
     * By name. The list of administrations only for an agent in more than one.
     *
     * @return list<Tool>
     */
    public function for(Requester $agent, int $administration, bool $isAcross = false): array
    {
        $tools = [];

        foreach ($this->actions as $action) {
            $definition = Definition::of($action);
            $name = $definition->operation->name;

            if (($isAcross || $name !== Agent::ADMINISTRATIONS_TOOL) && $this->mayCall($agent, $administration, $definition->operation)) {
                $tools[$name] = $this->tool($action);
            }
        }

        ksort($tools);

        return array_values($tools);
    }

    /**
     * What the agent may call in any of its administrations, by name, each with the administration as a required
     * argument. The runner decides per administration (ADR-0021).
     *
     * @param  array<int, Requester>  $agents  by administration
     * @return list<Tool>
     */
    public function across(array $agents): array
    {
        $tools = [];

        foreach ($agents as $administration => $agent) {
            foreach ($this->for($agent, $administration, isAcross: true) as $tool) {
                $tools[$tool->name] ??= $tool->name === Agent::ADMINISTRATIONS_TOOL ? $tool : $this->inAdministration($tool);
            }
        }

        ksort($tools);

        return array_values($tools);
    }

    /**
     * One tool of an agent in more than one administration, by name, without reading a permission: the runner reads
     * them, only in the administration that the call names (ADR-0021).
     */
    public function named(string $name): ?Tool
    {
        $action = array_find($this->actions, fn (string $action): bool => Definition::of($action)->operation->name === $name);

        if ($action === null || ! $this->isOffered(Definition::of($action)->operation)) {
            return null;
        }

        return $name === Agent::ADMINISTRATIONS_TOOL ? $this->tool($action) : $this->inAdministration($this->tool($action));
    }

    /** @param  class-string  $action */
    private function tool(string $action): Tool
    {
        $definition = Definition::of($action);
        $name = $definition->operation->name;
        $description = ['nl' => trans("openbalans::tools.{$name}", [], 'nl'), 'en' => trans("openbalans::tools.{$name}", [], 'en')];

        return new Tool($name, $action, $definition->operation->permission, array_map(strval(...), $description), PlainData::shape($definition->input));
    }

    private function inAdministration(Tool $tool): Tool
    {
        $input = $tool->input;
        $input['properties'] = [...(is_array($input['properties'] ?? null) ? $input['properties'] : []), Agent::ADMINISTRATION => ['type' => 'integer']];
        $input['required'] = [...(is_array($input['required'] ?? null) ? $input['required'] : []), Agent::ADMINISTRATION];

        return new Tool($tool->name, $tool->action, $tool->permission, $tool->description, $input);
    }

    /** What the runner would refuse anyway: final work, confirmation and a fresh sign-in are for a person in the app (AI-1, MCP-3). */
    private function isOffered(Operation $operation): bool
    {
        $isFinal = in_array($operation->permission, [Permission::Post, Permission::Manage], true);

        return $operation->scope === Scope::Administration && ! $isFinal && ! $operation->needsConfirmation && ! $operation->needsFreshSignIn;
    }

    private function mayCall(Requester $agent, int $administration, Operation $operation): bool
    {
        return $this->isOffered($operation) && app(Permissions::class)->allows($agent, $administration, $operation)
            && ($agent->extension === null || app(ExtensionPermissions::class)->allows($agent->extension, $administration, $operation));
    }
}
