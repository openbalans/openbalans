<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class ChangeRoleInput implements Input
{
    public function __construct(public int $user, public Role $role) {}
}
