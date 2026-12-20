<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Closure;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Account\AccountRefusal;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Installation\AppUrl;
use Openbalans\Platform\Members\CurrentUser;
use Openbalans\Platform\Models\Passkey;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/**
 * How the person who asks signs in, and what holds for every change of it: one complete method stays (SEC-1), and only the
 * current sign-in. Prove a new method first, then lock the person, then change.
 */
final readonly class OwnMethods
{
    public function __construct(private CurrentUser $current, private SignIns $signIns, private AppUrl $appUrl, private AppSecrets $secrets) {}

    public function person(): User
    {
        return User::query()->findOrFail($this->current->id());
    }

    /** Two changes at the same time wait for each other here, so they cannot remove the last two methods together. */
    public function lock(): User
    {
        return User::query()->lockForNoKeyUpdate()->findOrFail($this->current->id());
    }

    /** With an app that works: one whose secret cannot be read any more is no way to sign in. */
    public function hasPassword(User $person): bool
    {
        return $person->password !== null && $this->secrets->of($person) !== null;
    }

    /** A password comes with an app exactly when there is none yet, so nobody gets half a method. */
    public function expectPassword(User $person, #[SensitiveParameter] ?string $password): void
    {
        if ($this->hasPassword($person) === ($password !== null)) {
            throw new Refused(Refused::INVALID_INPUT, ['password' => $password === null ? 'required' : 'not_needed']);
        }
    }

    public function needPassword(User $person): void
    {
        if (! $this->hasPassword($person)) {
            throw new Refused(AccountRefusal::NO_PASSWORD);
        }
    }

    /** Lock the person first. */
    public function passkey(User $person, int $passkey): Passkey
    {
        return Passkey::query()->where('user_id', $person->id)->lockForUpdate()->findOrFail($passkey);
    }

    /** Call it after removing one: the refusal brings that back. A password that wrong codes closed does not count, until a new app opens it again. */
    public function keepOne(User $person): void
    {
        $hasPasskey = $this->appUrl->allowsPasskeys() && Passkey::query()->where('user_id', $person->id)->lockForUpdate()->first() instanceof Passkey;

        $isOpen = $this->hasPassword($person) && $person->code_failures < PasswordRoute::MAX_CODE_FAILURES;

        if (! $hasPasskey && ! $isOpen) {
            throw new Refused(AccountRefusal::LAST_METHOD);
        }
    }

    /**
     * Makes a mistake a refusal. There is nothing to guess here, so no counter has to stay.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function check(Closure $work): mixed
    {
        try {
            return $work();
        } catch (SetupMistake $mistake) {
            throw new Refused($mistake->failure, $mistake->fields);
        }
    }

    /** For what changes no access: an outcome of its own makes the log keep it for a year only (ADR-0009). */
    public function concludeWithoutChange(Changes $changes, string $outcome): void
    {
        $changes->concluded($outcome);
    }

    /** The last step of every change. */
    public function finish(): SignInOutcome
    {
        return new SignInOutcome($this->signIns->keepOnlyCurrent(), null, null);
    }
}
