<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

use Openbalans\Core\Utf16;

/** What a client calls itself. Untrusted: anybody can register any name, so it is shown as the client's own claim (MCP-5). */
final class ClientName
{
    public const int MAX = 100;

    /** Without control and format characters, such as a reversal of the text direction. Null when it is no text or too long. */
    public static function clean(mixed $name): ?string
    {
        if ($name === null) {
            return '';
        }

        if (! is_string($name) || ! mb_check_encoding($name, 'UTF-8')) {
            return null;
        }

        $clean = trim((string) preg_replace('/\p{Z}+/u', ' ', (string) preg_replace('/\p{C}+/u', '', $name)));

        return Utf16::length($clean) <= self::MAX ? $clean : null;
    }
}
