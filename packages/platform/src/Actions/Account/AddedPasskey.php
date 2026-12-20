<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Output;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;

final readonly class AddedPasskey implements Output
{
    public function __construct(public int $passkey, public SignInOutcome $signIn) {}
}
