<?php

declare(strict_types=1);

namespace Tests\Fixtures\Contracts\Forbidden;

use Illuminate\Support\Collection;

interface ForbiddenContract
{
    public function items(): Collection;
}
