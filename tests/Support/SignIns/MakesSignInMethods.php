<?php

declare(strict_types=1);

namespace Tests\Support\SignIns;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Openbalans\Platform\Models\User;
use ParagonIE\ConstantTime\Base32;

/** An invented password and app secret, as if they were set up before. */
trait MakesSignInMethods
{
    protected const string PASSWORD = 'invented horse staple';

    /** The secret of the examples in RFC 6238. */
    protected const string SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    /** The lowest cost that Argon2 accepts. PasswordsTest checks the real one. */
    protected function useCheapHashes(): void
    {
        config(['hashing.argon.memory' => 8, 'hashing.argon.time' => 1]);
        Hash::forgetDrivers();
    }

    /** @param  array<string, mixed>  $values */
    protected function giveMethod(User $user, array $values = []): void
    {
        $user->forceFill(['password' => Hash::make(self::PASSWORD), 'totp_secret' => self::SECRET, 'totp_confirmed_at' => Date::now(), ...$values])->save();
    }

    /** Worked out here too, so a mistake in the package does not hide itself. */
    protected function code(int $windows = 0, string $secret = self::SECRET): string
    {
        $hash = hash_hmac('sha1', pack('J', intdiv(Date::now()->getTimestamp(), 30) + $windows), Base32::decodeUpper($secret), true);
        $number = unpack('N', $hash, ord($hash[19]) & 0xF)[1] & 0x7FFFFFFF;

        return substr(str_pad((string) $number, 10, '0', STR_PAD_LEFT), -6);
    }
}
