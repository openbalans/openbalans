<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Invitations;

use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class AcceptedAsNew implements Output
{
    /**
     * @param  int|null  $user  the number of the new account; null after a failure
     * @param  SignInOutcome|null  $signIn  for SignInSession; null after a failure
     * @param  list<string>  $recoveryCodes  show them once; they cannot be read again
     * @param  int|null  $administration  the one this person is in now; null for an installation right only, or after a failure
     */
    public function __construct(public ?int $user, public ?SignInOutcome $signIn, public array $recoveryCodes, public ?int $administration, public ?LinkFailure $failure) {}
}
