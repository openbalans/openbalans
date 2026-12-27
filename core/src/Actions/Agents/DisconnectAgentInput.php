<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class DisconnectAgentInput implements Input
{
    public function __construct(public int $agent) {}
}
