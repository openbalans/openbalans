<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class AgentSummary implements Output
{
    /** @param  list<string>  $permissions */
    public function __construct(
        public int $id,
        public int $administration,
        public string $administrationName,
        public string $label,
        public string $extension,
        public array $permissions,
        public string $connectedAt,
        public ?string $lastUsedAt,
    ) {}
}
