<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class BlockedUser implements Output
{
    public function __construct(public int $user, public bool $isBlocked) {}
}
