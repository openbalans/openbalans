<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\InstallationRight;

final readonly class RightInput implements Input
{
    public function __construct(public int $user, public InstallationRight $right) {}
}
