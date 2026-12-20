<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Models\RecoveryCode;
use ParagonIE\ConstantTime\Base32;
use SensitiveParameter;

/**
 * Codes on paper for somebody without their app. Each has 120 random bits, so a plain SHA-256 is enough (ASVS 6.5.2).
 * Written in the base32 of Crockford, which leaves out letters that look like another.
 */
final readonly class RecoveryCodes
{
    private const int CODES = 10;

    private const int BYTES = 15;

    private const string RFC_4648 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const string CROCKFORD = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * Replaces every earlier one. Lock the user first.
     *
     * @return list<string> to show once, in groups of four
     */
    public function renew(int $user): array
    {

        // Removing nothing would lock the place of other codes on MySQL, where two new people could then wait for each other.
        if (RecoveryCode::query()->where('user_id', $user)->exists()) {
            RecoveryCode::query()->where('user_id', $user)->delete();
        }

        $codes = [];

        for ($i = 0; $i < self::CODES; $i++) {
            $code = strtr(Base32::encodeUpperUnpadded(random_bytes(self::BYTES)), self::RFC_4648, self::CROCKFORD);
            RecoveryCode::query()->create(['user_id' => $user, 'code_hash' => hash('sha256', $code)]);
            $codes[] = implode('-', str_split($code, 4));
        }

        return $codes;
    }

    /**
     * One that still works, without using it up. Lock the user first: that is what makes a code work once. The lock here comes
     * after it in the order of ADR-0010.
     *
     * @param  int  $user  0 for nobody, which asks the same of the database
     */
    public function find(int $user, #[SensitiveParameter] string $code): ?RecoveryCode
    {
        return RecoveryCode::query()->where('user_id', $user)->where('code_hash', hash('sha256', $this->plain($code)))->whereNull('used_at')->lockForUpdate()->first();
    }

    /** How many still work. */
    public function left(int $user): int
    {
        return RecoveryCode::query()->where('user_id', $user)->whereNull('used_at')->count();
    }

    /** @param  RecoveryCode|null  $code  null when somebody used their app */
    public function use(?RecoveryCode $code): void
    {
        $code?->update(['used_at' => Date::now()]);
    }

    /** Without the spaces, dashes and small letters that people type, and with the letters that look like a digit as that digit. */
    private function plain(#[SensitiveParameter] string $code): string
    {
        return strtr(strtoupper((string) preg_replace('/[\p{Z}\p{Cc}\p{Pd}]+/u', '', $code)), 'OIL', '011');
    }
}
