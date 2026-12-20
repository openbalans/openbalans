<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Support\Facades\Date;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

/** The six digits of an authenticator app (RFC 6238). The only class that uses google2fa. */
final readonly class Totp
{
    private const int SECONDS = 30;

    /** Base32 has 5 bits per character, so this is 160 bits. */
    private const int SECRET_LENGTH = 32;

    public function __construct(private Google2FA $library) {}

    public function newSecret(): string
    {
        return $this->library->generateSecretKey(self::SECRET_LENGTH);
    }

    /** What an authenticator app reads from a QR code. */
    public function url(#[SensitiveParameter] string $secret, string $issuer, #[SensitiveParameter] string $email): string
    {
        return $this->library->getQRCodeUrl($issuer, $email, $secret);
    }

    /** Anything else makes the library throw. */
    public static function isSecret(#[SensitiveParameter] string $secret): bool
    {
        return preg_match('/^[A-Z2-7]{'.self::SECRET_LENGTH.'}$/D', $secret) === 1;
    }

    /**
     * Which time window the code belongs to: this one or the previous one, when it is later than the last one used. Store it as
     * the last one, with the row locked, so a code works once. Otherwise null.
     *
     * @param  string|null  $secret  null for somebody without an app, which is never right but takes as long
     */
    public function window(#[SensitiveParameter] ?string $secret, #[SensitiveParameter] string $code, ?int $last): ?int
    {
        $now = intdiv(Date::now()->getTimestamp(), self::SECONDS);
        $found = null;

        // One at a time, because the window of the library itself also accepts the next code.
        foreach ([$now - 1, $now] as $window) {
            if ($this->library->verifyKey($secret ?? str_repeat('A', self::SECRET_LENGTH), $code, 0, $window, 0) === $window) {
                $found = $window;
            }
        }

        return $secret !== null && $found !== null && $found > ($last ?? 0) ? $found : null;
    }
}
