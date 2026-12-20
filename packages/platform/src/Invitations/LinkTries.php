<?php

declare(strict_types=1);

namespace Openbalans\Platform\Invitations;

use Closure;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\SignIns\Brakes;
use Openbalans\Platform\SignIns\Limit;
use Openbalans\Platform\SignIns\SetupMistake;
use Openbalans\Platform\SignIns\SignInResult;
use SensitiveParameter;

/** Runs everything that somebody does with a link, with the brake on guessing. Locks the IP address before anything else. */
final readonly class LinkTries
{
    public function __construct(private Brakes $brakes, private InvitationLinks $links) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $work  names the subject itself, and only fails before it gives anything
     * @return T|LinkFailure
     */
    public function run(#[SensitiveParameter] string $token, Changes $changes, Closure $work): mixed
    {
        $limit = Limit::link();
        $brake = $this->brakes->lockIp($limit);
        $secondsToWait = $this->brakes->secondsToWait($limit, $brake);

        if ($secondsToWait > 0) {
            $changes->of('installation', 1)->concluded(SignInResult::IpWaits->value, isRepeat: ! $this->brakes->isNewWait($brake, $secondsToWait));

            return new LinkFailure(LinkFailure::TOO_MANY, $secondsToWait, []);
        }

        try {
            return $work();
        } catch (SetupMistake $mistake) {
        } catch (Refused $refused) {
            $mistake = $refused->refusal === LinkFailure::INVALID_LINK ? new SetupMistake(LinkFailure::INVALID_LINK, guess: SignInResult::InvalidLink) : throw $refused;
        }

        if ($mistake->guess instanceof SignInResult) {
            $this->brakes->countFailure($limit, $brake);
        }

        $this->log($token, $mistake, $changes);

        return new LinkFailure($mistake->failure, null, $mistake->fields);
    }

    /** Logged the first time only, because a link can be opened without end (ADR-0012). */
    public function opened(int $invitation, bool $isFirst, Changes $changes): void
    {
        $changes->of('invitation', $invitation)->concluded('opened', isRepeat: ! $isFirst);
    }

    /**
     * For the first step of a new method. Not logged: nothing was done yet, and it can be asked without end (ADR-0012).
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T|LinkFailure
     */
    public function start(#[SensitiveParameter] string $token, Changes $changes, Closure $work): mixed
    {
        return $this->run($token, $changes, function () use ($changes, $work): mixed {
            $question = $work();
            $changes->of('installation', 1)->concluded('asked', isRepeat: true);

            return $question;
        });
    }

    /** A mistake with a good link, such as a weak password, did nothing and has no limit, so it is not logged. */
    private function log(#[SensitiveParameter] string $token, SetupMistake $mistake, Changes $changes): void
    {
        $invitation = $this->links->number($token);
        $changes->of($invitation === null ? 'installation' : 'invitation', $invitation ?? 1)
            ->concluded($mistake->guess->value ?? 'mistake', isRepeat: ! $mistake->guess instanceof SignInResult);
    }
}
