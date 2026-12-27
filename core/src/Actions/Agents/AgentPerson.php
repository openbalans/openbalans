<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Actions\Administrations\Person;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class AgentPerson implements Output
{
    /** @param  list<AgentSummary>  $agents  that still work */
    public function __construct(public Person $person, public array $agents) {}
}
