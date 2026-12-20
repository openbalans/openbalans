<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Openbalans\Contracts\Actions\Changes;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;

final readonly class SignInTry
{
    /**
     * @param  bool  $isRepeat  the IP address still waits, which the log has already
     * @param  bool  $usedRecoveryCode  instead of an app code
     */
    public function __construct(public SignInResult $result, public ?int $user = null, private int $secondsToWait = 0, public bool $isRepeat = false, public bool $usedRecoveryCode = false) {}

    /** For the security log. */
    public function describe(Changes $changes): void
    {
        $changes->concluded($this->result->value, $this->isRepeat);

        if ($this->usedRecoveryCode) {
            $changes->changed('used_recovery_code', false, true);
        }
    }

    public function isAccepted(): bool
    {
        return $this->result === SignInResult::Accepted;
    }

    /** What whoever tried may hear about it. */
    public function failure(): SignInOutcome
    {
        return $this->result === SignInResult::IpWaits
            ? new SignInOutcome(null, SignInOutcome::TOO_MANY, $this->secondsToWait)
            : new SignInOutcome(null, SignInOutcome::FAILED, null);
    }
}
