<?php

declare(strict_types=1);

namespace Example\Ping\Actions;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class Pong implements Output
{
    public function __construct(public int $number) {}
}
