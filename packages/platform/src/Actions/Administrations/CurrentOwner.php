<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Output;

final readonly class CurrentOwner implements Output
{
    public function __construct(public int $user, public string $name, public bool $isSuspended) {}
}
