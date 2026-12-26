<?php

declare(strict_types=1);

namespace Tests\Support\Extensions\Bank;

use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Contracts\Extensions\Declaration;

final class Extension implements Declaration
{
    public function name(): array
    {
        return ['nl' => 'Voorbeeldbank', 'en' => 'Example bank'];
    }

    public function description(): array
    {
        return ['nl' => 'Haalt verzonnen bankregels op.', 'en' => 'Fetches invented bank lines.'];
    }

    public function capabilities(): array
    {
        return [Capability::Read, Capability::Propose, Capability::Manage, Capability::Internet];
    }
}
