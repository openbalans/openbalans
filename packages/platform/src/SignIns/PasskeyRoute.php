<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Models\Passkey;
use Openbalans\Platform\Models\PasskeyChallenge;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/**
 * Signing in with a passkey, and confirming with one. Its failures count for the IP address only, apart from those of passwords, so nobody can close
 * this route for somebody else.
 */
final readonly class PasskeyRoute
{
    public function __construct(private Brakes $brakes, private PasskeyCheck $check, private PasskeyChallenges $challenges) {}

    /** For the browser, as JSON. */
    public function ask(): string
    {
        return $this->check->question($this->challenges->make(ChallengePurpose::SignIn));
    }

    /** The same to confirm, with the passkeys that this person can choose from. */
    public function askToConfirm(int $user): string
    {
        return $this->check->question($this->challenges->make(ChallengePurpose::Confirm, SetupFor::user($user)), Passkey::idsOf($user));
    }

    /**
     * Locks the IP address, the challenge, the user and then the passkey.
     *
     * @param  int|null  $confirming  who is signed in and confirms; null for signing in
     */
    public function try(#[SensitiveParameter] string $answer, ?int $confirming = null): SignInTry
    {
        $limit = Limit::passkey();
        $brake = $this->brakes->lockIp($limit);
        $secondsToWait = $this->brakes->secondsToWait($limit, $brake);

        if ($secondsToWait > 0) {
            return new SignInTry(SignInResult::IpWaits, secondsToWait: $secondsToWait, isRepeat: ! $this->brakes->isNewWait($brake, $secondsToWait));
        }

        $try = $this->judge($this->check->read($answer), $confirming);

        if (! $try->isAccepted()) {
            $this->brakes->countFailure($limit, $brake);
        }

        return $try;
    }

    private function judge(?PasskeyAnswer $answer, ?int $confirming): SignInTry
    {
        [$purpose, $for] = $confirming === null ? [ChallengePurpose::SignIn, null] : [ChallengePurpose::Confirm, SetupFor::user($confirming)];

        if (! $answer instanceof PasskeyAnswer || ! $this->challenges->take($answer->challenge, $purpose, $for) instanceof PasskeyChallenge) {
            return new SignInTry(SignInResult::NoChallenge);
        }

        $owner = $confirming ?? Passkey::query()->where('credential_id', $answer->credentialId)->value('user_id');
        $user = User::query()->whereKey($owner ?? 0)->lockForNoKeyUpdate()->first();
        $passkey = Passkey::query()->where('credential_id', $answer->credentialId)->where('user_id', $user->id ?? 0)->lockForUpdate()->first();

        if (! $user instanceof User || ! $passkey instanceof Passkey) {
            return new SignInTry(SignInResult::UnknownPasskey);
        }

        $key = $this->check->accept($answer, $passkey->credential);

        if ($key === null) {
            return new SignInTry(SignInResult::WrongPasskey, $user->id);
        }

        if ($user->blocked_at !== null) {
            return new SignInTry(SignInResult::Blocked, $user->id);
        }

        $passkey->update(['credential' => $key, 'last_used_at' => Date::now()]);

        return new SignInTry(SignInResult::Accepted, $user->id);
    }
}
