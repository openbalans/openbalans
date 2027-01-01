<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Actions\Administrations\AdministrationOutput;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class AgentAdministrations implements Output
{
    /** @param  list<AdministrationOutput>  $administrations */
    public function __construct(public array $administrations) {}
}
