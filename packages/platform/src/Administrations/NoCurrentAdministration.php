<?php

declare(strict_types=1);

namespace Openbalans\Platform\Administrations;

use LogicException;

final class NoCurrentAdministration extends LogicException
{
    public function __construct()
    {
        parent::__construct('No administration is set, so its data cannot be used.');
    }
}
