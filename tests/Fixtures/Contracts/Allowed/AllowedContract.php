<?php

declare(strict_types=1);

namespace Tests\Fixtures\Contracts\Allowed;

use DateTimeImmutable;
use Illuminate\Contracts\Support\Arrayable;

interface AllowedContract extends Arrayable
{
    public function date(): DateTimeImmutable;
}
