<?php

declare(strict_types=1);

namespace Openbalans\Contracts\Actions;

use Attribute;

#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class Text
{
    /** @param  int<1, max>  $max  characters */
    public function __construct(public int $max, public bool $newlines = false) {}
}
