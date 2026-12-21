<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class RightOutput implements Output
{
    /** The rights that the user has now. */
    public function __construct(public int $user, public bool $createAdministrations, public bool $manageInstallation) {}
}
