<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class ExtensionList implements Output
{
    /** @param  list<ExtensionSummary>  $extensions  in the order of their package names */
    public function __construct(public array $extensions) {}
}
