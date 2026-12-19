<?php

declare(strict_types=1);

namespace Openbalans\Platform\Invitations;

enum InvitationPurpose: string
{
    /** The first administrator of the installation. */
    case Install = 'install';

    /** The first owner of an administration that somebody made for them. */
    case FirstOwner = 'first_owner';

    /** A member of one administration, invited by an owner. */
    case Member = 'member';

    /** Somebody who may sign in, with or without installation rights. */
    case User = 'user';
}
