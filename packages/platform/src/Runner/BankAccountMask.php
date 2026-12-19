<?php

declare(strict_types=1);

namespace Openbalans\Platform\Runner;

/** Shortens an IBAN to its country and last four characters, so the log has no full bank account number (SEC-12). ADR-0006 says what it misses. */
final class BankAccountMask
{
    /** Spaces, dots, dashes, underscores, slashes and invisible joiners. */
    private const string SEPARATORS = '[\s._\p{Pd}\/\\\\\x{200B}-\x{200D}\x{2060}\x{FEFF}]*+';

    /** Our own ids are skipped: about one in a thousand has an IBAN in it by chance. */
    private const string UUID = '[0-9A-Fa-f]{8}(?:-[0-9A-Fa-f]{4}){3}-[0-9A-Fa-f]{12}';

    /** Looks ahead, so a number is also found inside what only looked like one. Not with the flag i, which lets other letters pass for s and k. */
    private const string START = '(?=([A-Za-z]{2}'.self::SEPARATORS.'[0-9]'.self::SEPARATORS.'[0-9](?:'.self::SEPARATORS.'[A-Za-z0-9]){11,30}+))';

    /** One in 97 ordinary texts passes the checksum, and words have few digits. */
    private const int MIN_DIGITS = 10;

    /** Masked whatever the checksum says, because it can be a typing error. */
    private const string DUTCH = '/^NL[0-9]{2}[A-Z]{4}[0-9]{10}$/D';

    /**
     * @param  array<string, mixed>  $values  also looks in lists inside it
     * @return array<string, mixed>
     */
    public static function in(array $values): array
    {
        return array_map(self::value(...), $values);
    }

    private static function value(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map(self::value(...), $value),
            is_string($value) => self::mask($value),
            default => $value,
        };
    }

    private static function mask(string $text): string
    {
        $count = preg_match_all('/'.self::UUID.'(*SKIP)(*FAIL)|'.self::START.'/u', $text, $matches, PREG_OFFSET_CAPTURE);

        // Such as broken UTF-8: what cannot be checked is not stored.
        if ($count === false) {
            return '****';
        }

        $masked = '';
        $offset = 0;

        foreach (self::numbers($matches[1]) as $start => $end) {
            $number = self::characters(substr($text, $start, $end - $start));
            $masked .= substr($text, $offset, $start - $offset).substr($number, 0, 2).'****'.substr($number, -4);
            $offset = $end;
        }

        return $masked.substr($text, $offset);
    }

    /**
     * @param  list<array{string, int}>  $candidates  text and where it starts
     * @return array<int, int> where a number starts and ends; two that overlap become one
     */
    private static function numbers(array $candidates): array
    {
        $numbers = [];
        $last = 0;

        foreach ($candidates as [$candidate, $start]) {
            $length = self::length($candidate);

            if ($length === null) {
                continue;
            }

            $last = $numbers !== [] && $start < $numbers[$last] ? $last : $start;
            $numbers[$last] = max($numbers[$last] ?? 0, $start + $length);
        }

        return $numbers;
    }

    /** How many bytes of the text are the number, or null when it is none. */
    private static function length(string $candidate): ?int
    {
        /** @var array<string, int> $lengths */
        static $lengths = require __DIR__.'/../../data/iban-lengths.php';

        $all = strtoupper(self::characters($candidate));
        $length = $lengths[substr($all, 0, 2)] ?? null;

        if ($length === null || strlen($all) < $length) {
            return null;
        }

        $number = substr($all, 0, $length);

        if (preg_match(self::DUTCH, $number) !== 1 && (preg_match_all('/[0-9]/', $number) < self::MIN_DIGITS || ! self::hasChecksum($number))) {
            return null;
        }

        preg_match('/^(?:[^A-Za-z0-9]*[A-Za-z0-9]){'.$length.'}/', $candidate, $part);

        return strlen($part[0] ?? '');
    }

    private static function characters(string $text): string
    {
        return (string) preg_replace('/[^A-Za-z0-9]/', '', $text);
    }

    /** ISO 13616: the first four characters go to the end, letters count as 10 to 35, and the remainder by 97 is 1. */
    private static function hasChecksum(string $number): bool
    {
        $remainder = 0;

        foreach (str_split(substr($number, 4).substr($number, 0, 4)) as $character) {
            $remainder = ctype_digit($character) ? ($remainder * 10 + (int) $character) % 97 : ($remainder * 100 + ord($character) - 55) % 97;
        }

        return $remainder === 1;
    }
}
