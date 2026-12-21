<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class NewRecoveryCodes implements Output
{
    /** @param  list<string>  $recoveryCodes  to show once */
    public function __construct(public array $recoveryCodes, public SignInOutcome $signIn) {}
}
