<?php

declare(strict_types=1);

namespace Example\Ping\Actions;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class PingInput implements Input
{
    public function __construct(public int $number) {}
}
