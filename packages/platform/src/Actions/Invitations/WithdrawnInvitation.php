<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Output;

final readonly class WithdrawnInvitation implements Output
{
    public function __construct(public int $invitation) {}
}
