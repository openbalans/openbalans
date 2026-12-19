<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * A person, in any number of administrations. What they may do is in Membership.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 */
final class User extends Model
{
    use UsesSingleTable;

    protected $fillable = ['name', 'email'];

    /**
     * Lowercase ASCII only, so an address looks and compares the same everywhere. Domains with other letters have an ASCII form.
     * Look an address up with this too: some databases ignore a space at the end, and others do not.
     */
    public static function normalizeEmail(string $email): string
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
}
