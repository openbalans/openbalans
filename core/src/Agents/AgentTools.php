<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents;

use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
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
     * By name.
     *
     * @return list<Tool>
     */
    public function for(Requester $agent, int $administration): array
    {
        $tools = [];

        foreach ($this->actions as $action) {
            $definition = Definition::of($action);
            $name = $definition->operation->name;

            if ($this->mayCall($agent, $administration, $definition->operation)) {
                $description = ['nl' => trans("openbalans::tools.{$name}", [], 'nl'), 'en' => trans("openbalans::tools.{$name}", [], 'en')];
                $tools[$name] = new Tool($name, $action, $definition->operation->permission, array_map(strval(...), $description), PlainData::shape($definition->input));
            }
        }

        ksort($tools);

        return array_values($tools);
    }

    /** What the runner would refuse anyway: final work, confirmation and a fresh sign-in are for a person in the app (AI-1, MCP-3). */
    private function mayCall(Requester $agent, int $administration, Operation $operation): bool
    {
        $isFinal = in_array($operation->permission, [Permission::Post, Permission::Manage], true);

        return $operation->scope === Scope::Administration && ! $isFinal && ! $operation->needsConfirmation && ! $operation->needsFreshSignIn
            && app(Permissions::class)->allows($agent, $administration, $operation)
            && ($agent->extension === null || app(ExtensionPermissions::class)->allows($agent->extension, $administration, $operation));
    }
}
