<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;
use Openbalans\Platform\Administrations\UsesSingleTable;
use RuntimeException;
use SensitiveParameter;

/**
 * A person, in any number of administrations. What they may do is in Membership.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property CarbonImmutable $created_at
 * @property string|null $password a hash, see Passwords
 * @property string|null $totp_secret encrypted in the database
 * @property CarbonImmutable|null $totp_confirmed_at the app only counts after one right code
 * @property int|null $totp_last_window the last time window of which a code was used, see Totp
 * @property int $password_failures in a row
 * @property int $code_failures in a row, each after the right password
 * @property CarbonImmutable|null $password_wait_until
 * @property CarbonImmutable|null $blocked_at
 */
final class User extends Model
{
    use UsesSingleTable;

    protected $fillable = ['name', 'email'];

    protected $hidden = ['password', 'totp_secret'];

    /** Asked for every action and every request, so blocking somebody works at once (SEC-5). */
    public static function mayAct(int $user): bool
    {
        return self::query()->whereKey($user)->whereNull('blocked_at')->exists();
    }

    /** @throws DecryptException when it is damaged or its key is gone */
    public function appSecret(): ?string
    {
        $secret = $this->getAttributeValue('totp_secret');

        return is_string($secret) ? $secret : null;
    }

    /**
     * Databases repeat the address in their message when it is taken, so that message is left out (SEC-12).
     *
     * @param  array{touch?: bool|null}  $options
     */
    public function save(array $options = []): bool
    {
        try {
            return parent::save($options);
        } catch (UniqueConstraintViolationException $exception) {
            throw new UniqueConstraintViolationException(
                (string) $exception->getConnectionName(), $exception->getSql(), [], new RuntimeException('This address already has an account.'),
            );
        }
    }

    /**
     * Lowercase ASCII only, so an address looks and compares the same everywhere. Domains with other letters have an ASCII form.
     * Look an address up with this too: some databases ignore a space at the end, and others do not.
     */
    public static function normalizeEmail(#[SensitiveParameter] string $email): string
    {
        $email = trim($email);
        // Before lowercasing, which turns some other letters into ASCII.
        $isValid = preg_match('/[^\x21-\x7E]/', $email) !== 1 && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;

        return $isValid ? strtolower($email) : throw new InvalidArgumentException('This is not a valid email address.');
    }

    /** @return Attribute<string, string> */
    protected function email(): Attribute
    {
        return Attribute::make(set: self::normalizeEmail(...));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime', 'totp_secret' => 'encrypted', 'totp_confirmed_at' => 'immutable_datetime', 'totp_last_window' => 'integer',
            'password_failures' => 'integer', 'code_failures' => 'integer', 'password_wait_until' => 'immutable_datetime', 'blocked_at' => 'immutable_datetime',
        ];
    }
}
