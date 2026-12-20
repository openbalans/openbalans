<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Openbalans\Platform\Actions\SignIns\SignInOutcome;

final readonly class SignInTry
{
    /** @param  bool  $isRepeat  the IP address still waits, which the log has already */
    public function __construct(public SignInResult $result, public ?int $user = null, private int $secondsToWait = 0, public bool $isRepeat = false) {}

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
