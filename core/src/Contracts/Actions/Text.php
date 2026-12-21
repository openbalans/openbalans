<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

use Attribute;

#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class Text
{
    /** @param  int<1, max>  $max  characters as SQL Server counts them, the strictest database: an emoji is two or more */
    public function __construct(public int $max, public bool $newlines = false) {}
}
