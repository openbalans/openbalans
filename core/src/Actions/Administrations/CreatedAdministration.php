<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Output;

/** With the invitation for its owner, see InvitationOutput. */
final readonly class CreatedAdministration implements Output
{
    public function __construct(public int $administration, public int $invitation, public string $token, public string $expiresAt) {}
}
