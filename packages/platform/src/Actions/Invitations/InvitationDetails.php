<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Output;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Invitations\InvitationPurpose;

/** Exactly what accepting gives. */
final readonly class InvitationDetails implements Output
{
    /**
     * @param  string|null  $email  null for the first administrator, who fills it in
     * @param  string|null  $invitedBy  the name of a person; null for the first administrator, whose link comes from the server
     * @param  string|null  $administration  its name
     * @param  bool  $hasAccount  whether this address has one, so its owner has to sign in first
     */
    public function __construct(
        public InvitationPurpose $purpose,
        public ?string $email,
        public ?string $invitedBy,
        public ?string $administration,
        public ?Role $role,
        public bool $createAdministrations,
        public bool $manageInstallation,
        public bool $hasAccount,
    ) {}
}
