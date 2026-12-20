<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Output;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;

final readonly class Recovered implements Output
{
    /**
     * @param  SignInOutcome|null  $signIn  for SignInSession; null after a failure
     * @param  list<string>  $recoveryCodes  show them once; they cannot be read again
     * @param  int  $suspendedMemberships  in which an owner has to let this person in again
     */
    public function __construct(public ?SignInOutcome $signIn, public array $recoveryCodes, public int $suspendedMemberships, public ?LinkFailure $failure) {}
}
