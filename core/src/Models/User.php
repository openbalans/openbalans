<?php

declare(strict_types=1);

namespace Openbalans\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;
use Openbalans\Core\Administrations\UsesSingleTable;
use ParagonIE\ConstantTime\Base64UrlSafe;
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
 * @property CarbonImmutable|null $password_set_at when this person chose it
 * @property string|null $totp_secret encrypted in the database
 * @property CarbonImmutable|null $totp_confirmed_at the app only counts after one right code
 * @property int|null $totp_last_window the last time window of which a code was used, see Totp
 * @property int $password_failures in a row
 * @property int $code_failures in a row, each after the right password
 * @property CarbonImmutable|null $password_wait_until
 * @property int $proof_failures wrong proofs with recovery links since the last recovery, see Proofs
 * @property CarbonImmutable|null $blocked_at
 * @property int|null $invited_by who vouched for the address, which nobody checked; null for the first administrator
 * @property string $webauthn_handle by which passkeys know this person, and which tells nothing about them
 */
final class User extends Model
{
    use UsesSingleTable;

    /** What is left without a password and an app. */
    public const array WITHOUT_PASSWORD = [
        'password' => null, 'password_set_at' => null, 'totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_window' => null,
        'password_failures' => 0, 'code_failures' => 0, 'password_wait_until' => null,
    ];

    /** Not users, because an ordinary Laravel application already has a table with that name (ADR-0015). */
    protected $table = 'people';

    protected $fillable = ['name', 'email'];

    protected $hidden = ['password', 'totp_secret', 'webauthn_handle'];

    protected static function booted(): void
    {
        // Returns nothing, because any answer keeps later listeners from running.
        self::creating(function (self $user): void {
            $user->setAttribute('webauthn_handle', $user->getAttribute('webauthn_handle') ?? self::newWebauthnHandle());
        });
    }

    /** base64url of 32 random bytes. */
    public static function newWebauthnHandle(): string
    {
        return Base64UrlSafe::encodeUnpadded(random_bytes(32));
    }

    /**
     * Asked for every action and every request, so blocking somebody works at once (SEC-5).
     *
     * @phpstan-impure the answer can change while waiting for a lock
     */
    public static function mayAct(int $user): bool
    {
        return self::query()->whereKey($user)->whereNull('blocked_at')->exists();
    }

    /** @param  string  $address  normalized */
    public static function isTaken(#[SensitiveParameter] string $address): bool
    {
        return self::query()->where('email', $address)->exists();
    }

    /** @throws DecryptException when it is damaged or its key is gone */
    public function appSecret(): ?string
    {
        $secret = $this->getAttributeValue('totp_secret');

        return is_string($secret) ? $secret : null;
    }

    /**
     * Compares the app secret as it is stored. Laravel decrypts the old one, which fails when its key is gone, so a new app could
     * never replace it.
     *
     * @param  string  $key
     */
    public function originalIsEquivalent($key): bool
    {
        // One that was not loaded always counts as changed, as Laravel has it.
        return $key === 'totp_secret' && array_key_exists($key, $this->original)
            ? $this->original[$key] === ($this->getAttributes()[$key] ?? null)
            : parent::originalIsEquivalent($key);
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
            'created_at' => 'immutable_datetime', 'password_set_at' => 'immutable_datetime', 'totp_secret' => 'encrypted', 'totp_confirmed_at' => 'immutable_datetime', 'totp_last_window' => 'integer',
            'password_failures' => 'integer', 'code_failures' => 'integer', 'proof_failures' => 'integer', 'password_wait_until' => 'immutable_datetime', 'blocked_at' => 'immutable_datetime', 'invited_by' => 'integer',
        ];
    }
}
