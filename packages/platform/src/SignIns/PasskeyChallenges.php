<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Models\PasskeyChallenge;
use SensitiveParameter;

/** Random values for a passkey to sign. Only a hash is stored. */
final readonly class PasskeyChallenges
{
    public const int SECONDS = 5 * 60;

    /** @param  string|null  $handle  of the person who registers, which the passkey does not repeat in its answer */
    public function make(ChallengePurpose $purpose, ?SetupFor $for = null, ?string $handle = null): string
    {
        $challenge = random_bytes(32);
        PasskeyChallenge::query()->create([
            'challenge_hash' => hash('sha256', $challenge), 'purpose' => $purpose, 'made_for' => $for?->__toString(), 'webauthn_handle' => $handle,
            'expires_at' => Date::now()->addSeconds(self::SECONDS),
        ]);

        return $challenge;
    }

    /** Removing the row is what makes it work once, also for two tries at the same time. Null when it was not made for this. */
    public function take(#[SensitiveParameter] string $challenge, ChallengePurpose $purpose, ?SetupFor $for = null): ?PasskeyChallenge
    {
        $found = PasskeyChallenge::query()->where('challenge_hash', hash('sha256', $challenge))->where('purpose', $purpose)
            ->where('made_for', $for?->__toString())->where('expires_at', '>', Date::now())->first();

        return $found instanceof PasskeyChallenge && PasskeyChallenge::query()->whereKey($found->id)->delete() === 1 ? $found : null;
    }
}
