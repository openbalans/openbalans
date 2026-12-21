<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class OpenedInvitation implements Output
{
    /** One of both is null. */
    public function __construct(public ?InvitationDetails $invitation, public ?LinkFailure $failure) {}
}
