<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class RevokedGrant implements Output
{
    public function __construct(public int $grant) {}
}
