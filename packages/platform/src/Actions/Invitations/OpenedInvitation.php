<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Output;

final readonly class OpenedInvitation implements Output
{
    /** One of both is null. */
    public function __construct(public ?InvitationDetails $invitation, public ?LinkFailure $failure) {}
}
