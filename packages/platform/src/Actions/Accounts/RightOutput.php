<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Accounts;

use Openbalans\Contracts\Actions\Output;

final readonly class RightOutput implements Output
{
    /** The rights that the user has now. */
    public function __construct(public int $user, public bool $createAdministrations, public bool $manageInstallation) {}
}
