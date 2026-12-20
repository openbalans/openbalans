<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Output;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;

final readonly class NewRecoveryCodes implements Output
{
    /** @param  list<string>  $recoveryCodes  to show once */
    public function __construct(public array $recoveryCodes, public SignInOutcome $signIn) {}
}
