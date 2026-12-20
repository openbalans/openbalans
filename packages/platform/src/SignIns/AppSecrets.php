<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Actions\SignIns\AppQuestion;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/**
 * New secrets for an authenticator app. The browser keeps a sealed copy until the first right code, so nothing half-done is
 * stored, and nobody can choose a secret or use that of another.
 */
final readonly class AppSecrets
{
    private const int MINUTES = 60;

    public function __construct(private Totp $totp, private Repository $config) {}

    public function make(SetupFor $for, #[SensitiveParameter] string $email): AppQuestion
    {
        $secret = $this->totp->newSecret();
        $sealed = json_encode(['secret' => $secret, 'made_for' => (string) $for, 'until' => Date::now()->addMinutes(self::MINUTES)->getTimestamp()], JSON_THROW_ON_ERROR);

        return new AppQuestion($secret, $this->totp->url($secret, $this->config->string('app.name'), $email), Crypt::encryptString($sealed));
    }

    /** Of an app that works. Null when there is none, or when its secret is damaged or its key is gone. */
    public function of(User $user): ?string
    {
        try {
            $secret = $user->totp_confirmed_at === null ? null : $user->appSecret();
        } catch (DecryptException) {
            return null;
        }

        return $secret !== null && Totp::isSecret($secret) ? $secret : null;
    }

    /** Null when it is too late, made for another or not from here. */
    public function open(#[SensitiveParameter] string $sealed, SetupFor $for): ?string
    {
        try {
            $copy = json_decode(Crypt::decryptString($sealed), true);
        } catch (DecryptException) {
            return null;
        }

        $isGood = is_array($copy) && ($copy['made_for'] ?? null) === (string) $for && is_int($copy['until'] ?? null) && $copy['until'] > Date::now()->getTimestamp();

        return $isGood && is_string($copy['secret'] ?? null) ? $copy['secret'] : null;
    }
}
