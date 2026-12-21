<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Invitations\LinkFailure;
use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class Recovered implements Output
{
    /**
     * @param  SignInOutcome|null  $signIn  for SignInSession; null after a failure
     * @param  list<string>  $recoveryCodes  show them once; they cannot be read again
     * @param  int  $suspendedMemberships  in which an owner has to let this person in again
     */
    public function __construct(public ?SignInOutcome $signIn, public array $recoveryCodes, public int $suspendedMemberships, public ?LinkFailure $failure) {}
}
