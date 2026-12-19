<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Input;

final readonly class WithdrawInvitationInput implements Input
{
    public function __construct(public int $invitation) {}
}
