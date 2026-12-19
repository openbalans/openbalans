<?php

declare(strict_types=1);

namespace Openbalans\Contracts\Actions;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Operation
{
    /**
     * @param  string  $name  stays the same forever, because the log refers to it, such as "entries.reverse"
     * @param  bool  $needsConfirmation  the runner only checks for a user on the screen (MCP-3); the screen itself has to ask
     */
    public function __construct(
        public string $name,
        public Permission $permission,
        public bool $needsReason = false,
        public bool $needsConfirmation = false,
    ) {}
}
