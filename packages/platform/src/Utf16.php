<?php

declare(strict_types=1);

namespace Openbalans\Platform;

use SensitiveParameter;

/** Counts text as SQL Server does, the strictest database: an emoji takes two or more places. */
final class Utf16
{
    public static function length(#[SensitiveParameter] string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    /** Never leaves half a character. */
    public static function cut(string $text, int $max): string
    {
        return mb_convert_encoding(mb_strcut(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'), 0, $max * 2, 'UTF-16LE'), 'UTF-8', 'UTF-16LE');
    }
}
