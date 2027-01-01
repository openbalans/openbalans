<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

/**
 * Where a client may receive its code: an HTTPS address, or plain HTTP on the computer of the client itself with any
 * port (RFC 8252). No custom schemes, which any app can claim, and no fragments, which RFC 6749 forbids.
 */
final class RedirectUris
{
    private const array OWN_COMPUTER = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * Letters, digits, dots and hyphens, or an IPv6 address in brackets. A host in Unicode can look like another one
     * (IDN homographs), so such a client registers its punycode, which the person sees as it is.
     */
    private const string ASCII_HOST = '/^(?:[a-z0-9-]+(?:\.[a-z0-9-]+)*|\[[0-9a-f:.]+\])$/D';

    public static function isAllowed(mixed $uri): bool
    {
        // Also no spaces, control characters, fragments or backslashes, which browsers read in ways of their own.
        if (! is_string($uri) || strlen($uri) > 2000 || preg_match('/[\x00-\x20\x7f#\\\\]/', $uri) === 1) {
            return false;
        }

        $parts = parse_url($uri);

        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = $parts['scheme'] ?? '';
        $host = strtolower($parts['host'] ?? '');

        return preg_match(self::ASCII_HOST, $host) === 1 && str_starts_with($uri, "{$scheme}://")
            && ($scheme === 'https' || ($scheme === 'http' && in_array($host, self::OWN_COMPUTER, true)));
    }

    public static function isOwnComputer(string $uri): bool
    {
        return in_array(self::host($uri), self::OWN_COMPUTER, true);
    }

    /** Scheme, host and port, as a content security policy names it. */
    public static function origin(string $uri): string
    {
        $port = parse_url($uri, PHP_URL_PORT);

        return strtolower((string) parse_url($uri, PHP_URL_SCHEME)).'://'.self::host($uri).(is_int($port) ? ":{$port}" : '');
    }

    /** Only the host, which the person can check; the client chooses the rest. */
    public static function host(string $uri): string
    {
        return strtolower((string) parse_url($uri, PHP_URL_HOST));
    }
}
