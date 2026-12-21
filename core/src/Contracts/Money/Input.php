<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Money;

use SensitiveParameter;
use TypeError;

/**
 * PHP silently converts a float for callers without strict types, internal functions included. A native type
 * cannot prevent that, so the first function that receives a number accepts anything and checks it here.
 *
 * @internal
 */
final class Input
{
    public static function integer(#[SensitiveParameter] mixed $value): int
    {
        return is_int($value) ? $value : throw new TypeError('Expected an integer.');
    }

    public static function text(#[SensitiveParameter] mixed $value): string
    {
        return is_string($value) ? $value : throw new TypeError('Expected a string.');
    }
}
