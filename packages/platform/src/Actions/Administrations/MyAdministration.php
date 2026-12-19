<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Output;
use Openbalans\Platform\Actions\Members\Role;

final readonly class MyAdministration implements Output
{
    public function __construct(public int $administration, public string $name, public Role $role) {}
}
