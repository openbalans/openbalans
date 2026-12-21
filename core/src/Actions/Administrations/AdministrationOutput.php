<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class AdministrationOutput implements Output
{
    public function __construct(public int $administration, public string $name) {}
}
