<?php

declare(strict_types=1);

namespace Openbalans\Platform\Runner;

use LogicException;

final class InvalidAction extends LogicException
{
    public function __construct(string $class, string $problem)
    {
        parent::__construct("{$class} {$problem}");
    }
}
