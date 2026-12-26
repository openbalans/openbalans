<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class AdministrationChoice implements Input
{
    public function __construct(public int $administration) {}
}
