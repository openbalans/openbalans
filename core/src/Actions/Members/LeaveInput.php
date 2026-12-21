<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class LeaveInput implements Input
{
    public function __construct(public int $administration) {}
}
