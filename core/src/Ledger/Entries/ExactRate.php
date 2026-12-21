<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

use function is_string;
use function preg_replace;

/**
 * One spelling of a rate, without zeros at the start or end: 1.07. Databases add zeros, and SQL Server leaves out the first one.
 * SQLite keeps the text as it came, so 01.07 would differ there from the other databases, and from a retry spelled 1.07 (DB-1, LED-9).
 *
 * @implements CastsAttributes<string, string>
 */
final class ExactRate implements CastsAttributes
{
    public static function of(string $rate): string
    {
        return (string) preg_replace(['/^0+(?=\d)/', '/^\./', '/(\.\d*?)0+$/', '/\.$/'], ['', '0.', '$1', ''], $rate);
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return is_string($value) ? self::of($value) : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return is_string($value) ? self::of($value) : null;
    }
}
