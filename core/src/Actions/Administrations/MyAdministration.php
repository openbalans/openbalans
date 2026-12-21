<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class MyAdministration implements Output
{
    public function __construct(public int $administration, public string $name, public Role $role) {}
}
