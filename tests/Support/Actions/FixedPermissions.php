<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Runner\Permissions;

/** Grants rights in tests only. */
final readonly class FixedPermissions implements Permissions
{
    /** @param  list<Permission>  $granted */
    public function __construct(private array $granted) {}

    public function allows(Requester $requester, ?int $administration, Operation $operation): bool
    {
        return in_array($operation->permission, $this->granted, true);
    }
}
