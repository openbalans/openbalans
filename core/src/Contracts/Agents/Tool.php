<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Agents;

use Openbalans\Core\Contracts\Actions\Permission;

/** An action as an agent sees it (MCP-1). Run it with Runner::run($tool->action, $arguments). */
final readonly class Tool
{
    /**
     * @param  string  $name  of the operation, such as "entries.draft"; a client that allows no dots needs a name mapped from it, which the extension does
     * @param  class-string  $action  the class of the action
     * @param  Permission  $permission  that it needs, so a client can tell reading from proposing
     * @param  array{nl: string, en: string}  $description  what it does, in plain language
     * @param  array<string, mixed>  $input  its arguments as JSON Schema
     */
    public function __construct(public string $name, public string $action, public Permission $permission, public array $description, public array $input) {}
}
