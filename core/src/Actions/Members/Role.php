<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Permission;

/** Fixed, so every combination can be tested (ADR-0007). */
enum Role: string
{
    case Owner = 'owner';
    case Bookkeeper = 'bookkeeper';
    case Preparer = 'preparer';
    case Viewer = 'viewer';

    /** @return list<Permission> written out, so a new permission is not granted by accident */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner, self::Bookkeeper => [Permission::Read, Permission::Propose, Permission::Post, Permission::Manage],
            self::Preparer => [Permission::Read, Permission::Propose],
            self::Viewer => [Permission::Read],
        };
    }
}
