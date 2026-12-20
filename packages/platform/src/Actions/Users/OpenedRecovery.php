<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Output;
use Openbalans\Platform\Actions\Invitations\LinkFailure;

final readonly class OpenedRecovery implements Output
{
    /** One of both is null. */
    public function __construct(public ?RecoveryDetails $recovery, public ?LinkFailure $failure) {}
}
