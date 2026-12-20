<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Openbalans\Contracts\Actions\Changes;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;

/** What a try to confirm does with the current sign-in: make it fresh, or count the failure. */
final readonly class Confirmation
{
    public function __construct(private SignIns $signIns) {}

    public function finish(SignInTry $try, Changes $changes): SignInOutcome
    {
        $signIn = $this->signIns->lockCurrent();
        $try->describe($changes->of('sign_in', $signIn->id));

        if ($try->isAccepted()) {
            return new SignInOutcome($this->signIns->confirm($signIn), null, null);
        }

        if ($try->result !== SignInResult::IpWaits && $this->signIns->countFailure($signIn)) {
            $changes->changed('is_revoked', false, true);
        }

        return $try->failure();
    }
}
