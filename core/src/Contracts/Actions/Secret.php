<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

use Attribute;

/**
 * A password or code: passed on exactly as it was typed, and never repeated. Next to #[SensitiveParameter], which keeps it
 * out of stack traces.
 */
#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class Secret
{
    /** @param  int<1, max>  $max  characters */
    public function __construct(public int $max) {}
}
