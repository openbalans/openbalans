<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Extensions\Capability;

final readonly class CapabilityChoice implements Input
{
    public function __construct(public Capability $capability) {}
}
