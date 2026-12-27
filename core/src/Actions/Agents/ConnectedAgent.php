<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class ConnectedAgent implements Output
{
    /**
     * @param  list<string>  $permissions
     * @param  string  $token  shown this once, and never stored or logged
     */
    public function __construct(
        public int $id,
        public int $administration,
        public string $label,
        public string $extension,
        public array $permissions,
        public string $token,
    ) {}
}
