<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Models\Passkey;
use Openbalans\Platform\Models\PasskeyChallenge;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/**
 * Signing in with a passkey. Its failures count for the IP address only, apart from those of passwords, so nobody can close
 * this route for somebody else.
 */
final readonly class PasskeyRoute
{
    public const int CHALLENGE_SECONDS = 5 * 60;

    public function __construct(private Brakes $brakes, private PasskeyCheck $check) {}

    /** For the browser, as JSON. Only a hash of the challenge is stored. */
    public function ask(): string
    {
        $challenge = random_bytes(32);
        PasskeyChallenge::query()->create(['challenge_hash' => hash('sha256', $challenge), 'expires_at' => Date::now()->addSeconds(self::CHALLENGE_SECONDS)]);

        return $this->check->question($challenge);
    }

    /** Locks the IP address, the challenge, the user and then the passkey. */
    public function try(#[SensitiveParameter] string $answer): SignInTry
    {
        $limit = Limit::passkey();
        $brake = $this->brakes->lockIp($limit);
        $secondsToWait = $this->brakes->secondsToWait($limit, $brake);

        if ($secondsToWait > 0) {
            return new SignInTry(SignInResult::IpWaits, secondsToWait: $secondsToWait, isRepeat: ! $this->brakes->isNewWait($brake, $secondsToWait));
        }

        $try = $this->judge($this->check->read($answer));

        if (! $try->isAccepted()) {
            $this->brakes->countFailure($limit, $brake);
        }

        return $try;
    }

    private function judge(?PasskeyAnswer $answer): SignInTry
    {
        if (! $answer instanceof PasskeyAnswer || ! $this->takeChallenge($answer->challenge)) {
            return new SignInTry(SignInResult::NoChallenge);
        }

        $owner = Passkey::query()->where('credential_id', $answer->credentialId)->value('user_id');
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

    /** Removing the row is what makes it work once, also for two tries at the same time. */
    private function takeChallenge(#[SensitiveParameter] string $challenge): bool
    {
        return PasskeyChallenge::query()->where('challenge_hash', hash('sha256', $challenge))->where('expires_at', '>', Date::now())->delete() === 1;
    }
}
