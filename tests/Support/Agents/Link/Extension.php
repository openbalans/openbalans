<?php

declare(strict_types=1);

namespace Tests\Support\Agents\Link;

use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Contracts\Extensions\Declaration;

/** An invented extension that serves agents, as the MCP extension will. */
final class Extension implements Declaration
{
    /** @var list<Capability> */
    public static array $capabilities = [Capability::Read, Capability::Propose];

    public function name(): array
    {
        return ['nl' => 'Voorbeeldkoppeling', 'en' => 'Example link'];
    }

    public function description(): array
    {
        return ['nl' => 'Laat een verzonnen agent handelen.', 'en' => 'Lets an invented agent act.'];
    }

    public function capabilities(): array
    {
        return self::$capabilities;
    }
}
