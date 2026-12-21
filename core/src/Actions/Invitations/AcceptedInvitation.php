<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class AcceptedInvitation implements Output
{
    /** @param  int|null  $administration  the one this person is in now; null for an installation right only, or after a failure */
    public function __construct(public ?int $administration, public ?LinkFailure $failure) {}
}
