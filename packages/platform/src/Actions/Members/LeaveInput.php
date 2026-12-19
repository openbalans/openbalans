<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

use Openbalans\Contracts\Actions\Input;

final readonly class LeaveInput implements Input
{
    public function __construct(public int $administration) {}
}
