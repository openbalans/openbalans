<?php

declare(strict_types=1);

namespace Openbalans\Platform\Invitations;

use LogicException;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Platform\Actions\Members\Role;

/** What an invitation gives by its purpose, whatever else its row holds: a place in one administration, or installation rights, never both. */
final readonly class Promise
{
    /** @param  list<InstallationRight>  $rights */
    private function __construct(public ?int $administration, public ?Role $role, public array $rights) {}

    /** @param  list<string>|null  $rights */
    public static function of(InvitationPurpose $purpose, ?int $administration, ?Role $role, ?array $rights): self
    {
        return match ($purpose) {
            InvitationPurpose::Install, InvitationPurpose::User => new self(null, null, array_map(InstallationRight::from(...), $rights ?? [])),
            InvitationPurpose::Recovery => throw new LogicException('A recovery link promises nothing.'),
            InvitationPurpose::FirstOwner, InvitationPurpose::Member => $administration === null || ! $role instanceof Role
                ? throw new LogicException('This invitation names no administration or role.')
                : new self($administration, $role, []),
        };
    }
}
