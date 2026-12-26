<?php

declare(strict_types=1);

namespace Tests\Support\Extensions\Shop;

use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Contracts\Extensions\Declaration;

final class Extension implements Declaration
{
    public function name(): array
    {
        return ['nl' => 'Voorbeeldwinkel', 'en' => 'Example shop'];
    }

    public function description(): array
    {
        return ['nl' => 'Boekt verzonnen verkopen.', 'en' => 'Posts invented sales.'];
    }

    public function capabilities(): array
    {
        return [Capability::Read, Capability::Post];
    }
}
