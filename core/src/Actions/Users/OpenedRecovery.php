<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Invitations\LinkFailure;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class OpenedRecovery implements Output
{
    /** One of both is null. */
    public function __construct(public ?RecoveryDetails $recovery, public ?LinkFailure $failure) {}
}
