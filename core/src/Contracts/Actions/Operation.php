<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Operation
{
    /**
     * @param  string  $name  stays the same forever, because the log refers to it, such as "entries.reverse"
     * @param  bool  $needsConfirmation  the runner only checks for a user on the screen (MCP-3); the screen itself has to ask
     * @param  bool  $needsOwner  only an owner of the administration, next to the permission
     * @param  bool  $needsFreshSignIn  the person has just proven again who they are (SEC-3)
     * @param  Scope  $scope  outside an administration, the permission only says whether the action reads (Read) or writes (Manage)
     * @param  InstallationRight|null  $installationRight  for the scope Installation; without one only the system or a guest can run it, when a fixed list names the action
     */
    public function __construct(
        public string $name,
        public Permission $permission,
        public bool $needsReason = false,
        public bool $needsConfirmation = false,
        public bool $needsOwner = false,
        public bool $needsFreshSignIn = false,
        public Scope $scope = Scope::Administration,
        public ?InstallationRight $installationRight = null,
    ) {}
}
