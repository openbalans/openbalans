<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class InvitationOutput implements Output
{
    /**
     * @param  string  $token  the secret part of the link. Show it once; it cannot be read again
     * @param  string  $expiresAt  ISO 8601 in UTC, the first moment that the link no longer works
     */
    public function __construct(public int $invitation, public string $token, public string $expiresAt) {}
}
