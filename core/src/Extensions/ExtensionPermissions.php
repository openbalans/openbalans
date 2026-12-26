<?php

declare(strict_types=1);

namespace Openbalans\Core\Extensions;

use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Contracts\Extensions\Capability;

/**
 * What a requester may do through an extension, next to what Permissions allows the requester (ADR-0007): the least of
 * both counts. Read again for every action, so turning an extension off applies from the next call on.
 */
final readonly class ExtensionPermissions
{
    public function __construct(private Extensions $extensions) {}

    public function allows(string $package, ?int $administration, Operation $operation): bool
    {
        // Outside an administration are people, rights and extensions, and an owner manages the members.
        if ($administration === null || $operation->scope !== Scope::Administration || $operation->needsOwner) {
            return false;
        }

        $extension = $this->extensions->find($package);

        if (! $extension instanceof Installed) {
            return false;
        }

        $approved = $this->extensions->approvedIn($package, $administration);
        $capability = Capability::of($operation->permission);

        // What it declares now, and what was approved: a newer version gets no more until it is turned on again.
        return $approved !== null && in_array($capability, $extension->declaration->capabilities(), true) && in_array($capability, $approved, true);
    }
}
