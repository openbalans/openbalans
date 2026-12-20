<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Input;

final readonly class UserInput implements Input
{
    public function __construct(public int $user) {}
}
