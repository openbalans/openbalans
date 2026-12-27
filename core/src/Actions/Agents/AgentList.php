<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class AgentList implements Output
{
    /** @param  list<AgentSummary>  $agents */
    public function __construct(public array $agents) {}
}
