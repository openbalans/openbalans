<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Actions\SignIns\PasskeyQuestion;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class StartPasskeyOutcome implements Output
{
    /** One of both is null. */
    public function __construct(public ?PasskeyQuestion $passkey, public ?LinkFailure $failure) {}
}
