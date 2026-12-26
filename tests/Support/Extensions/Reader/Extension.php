<?php

declare(strict_types=1);

namespace Tests\Support\Extensions\Reader;

use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Contracts\Extensions\Declaration;

final class Extension implements Declaration
{
    public function name(): array
    {
        return ['nl' => 'Voorbeeldlezer', 'en' => 'Example reader'];
    }

    public function description(): array
    {
        return ['nl' => 'Leest verzonnen notities.', 'en' => 'Reads invented notes.'];
    }

    public function capabilities(): array
    {
        return [Capability::Read];
    }
}
