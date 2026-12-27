<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class ConnectAgentInput implements Input
{
    /** @param  string  $extension  the package of the only extension through which the agent may come in, such as "openbalans/mcp" */
    public function __construct(
        public int $administration,
        #[Text(100)] public string $label,
        #[Text(100)] public string $extension,
        public bool $propose = false,
    ) {}
}
