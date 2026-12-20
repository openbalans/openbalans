<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Output;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;

final readonly class StartPasskeyOutcome implements Output
{
    /** One of both is null. */
    public function __construct(public ?PasskeyQuestion $passkey, public ?LinkFailure $failure) {}
}
