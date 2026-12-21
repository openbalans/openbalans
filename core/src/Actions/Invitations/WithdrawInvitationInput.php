<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Input;

final readonly class WithdrawInvitationInput implements Input
{
    public function __construct(public int $invitation) {}
}
