<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class MyAdministrations implements Output
{
    /** @param  list<MyAdministration>  $administrations */
    public function __construct(public array $administrations) {}
}
