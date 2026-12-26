<?php

declare(strict_types=1);

namespace Openbalans\Core\Extensions;

use Openbalans\Core\Contracts\Extensions\Capability;

/** How an extension was turned on. */
final readonly class Activation
{
    /**
     * @param  list<Capability>  $capabilities  that the administrator approved
     * @param  list<int>  $administrations  empty when it is on for all
     */
    public function __construct(
        public int $id,
        public string $version,
        public array $capabilities,
        public bool $allAdministrations,
        public array $administrations,
    ) {}

    /** For the log. */
    public function describeAdministrations(): string
    {
        return $this->allAdministrations ? 'all' : implode(',', $this->administrations);
    }

    public function describeCapabilities(): string
    {
        return implode(',', array_map(fn (Capability $capability): string => $capability->value, $this->capabilities));
    }
}
