<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Administrations\Person;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class UserSummary implements Output
{
    /** @param  Person|null  $invitedBy  who vouches for the address, which nobody checked (ADR-0012); null for the first administrator */
    public function __construct(
        public int $user,
        public string $name,
        public string $email,
        public bool $createAdministrations,
        public bool $manageInstallation,
        public bool $isBlocked,
        public ?Person $invitedBy,
    ) {}
}
