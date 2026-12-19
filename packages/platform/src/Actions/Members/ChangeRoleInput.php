<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

use Openbalans\Contracts\Actions\Input;

final readonly class ChangeRoleInput implements Input
{
    public function __construct(public int $user, public Role $role) {}
}
