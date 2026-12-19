<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\InstallationRight;

final readonly class RightInput implements Input
{
    public function __construct(public int $user, public InstallationRight $right) {}
}
