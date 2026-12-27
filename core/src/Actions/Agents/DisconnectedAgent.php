<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class DisconnectedAgent implements Output
{
    public function __construct(public int $id) {}
}
