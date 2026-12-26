<?php

declare(strict_types=1);

namespace Tests\Support\Extensions\Odd;

use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Contracts\Extensions\Declaration;

/** Declares what a test sets. Not offered until a test makes it valid. */
final class Extension implements Declaration
{
    /** @var array<mixed> */
    public static array $name = [];

    /** @var array<mixed> */
    public static array $description = ['nl' => 'Vreemd.', 'en' => 'Odd.'];

    /** @var array<mixed> */
    public static array $capabilities = [Capability::Read];

    public function name(): array
    {
        return self::$name;
    }

    public function description(): array
    {
        return self::$description;
    }

    public function capabilities(): array
    {
        return self::$capabilities;
    }
}
