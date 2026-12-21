<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

use Attribute;

#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class ListOf
{
    /**
     * @param  class-string<Input>  $item  an input without a list of its own
     * @param  int  $max  items, from 1 to 1000; the runner refuses another number, also from code that no analysis checks
     */
    public function __construct(public string $item, public int $max) {}
}
