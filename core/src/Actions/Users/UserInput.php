<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class UserInput implements Input
{
    public function __construct(public int $user) {}
}
