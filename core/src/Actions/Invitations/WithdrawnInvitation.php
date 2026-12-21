<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class WithdrawnInvitation implements Output
{
    public function __construct(public int $invitation) {}
}
