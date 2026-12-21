<?php

declare(strict_types=1);

namespace Openbalans\Core\Administrations;

use LogicException;

final class OtherAdministration extends LogicException
{
    public function __construct()
    {
        parent::__construct('This record belongs to another administration than the current one.');
    }
}
