<?php

declare(strict_types=1);

namespace Openbalans\Mcp;

use BackedEnum;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;

/**
 * The result of a tool call: the output as it is, totals and source references included (MCP-4), as structured content and
 * as JSON text for clients that read only text.
 *
 * Every text is wrapped as {"untrusted_text": ...}, because it may come from a document or a person (MCP-5), unless it
 * has the fixed shape of an id, date, amount, currency, requester or fingerprint, which cannot carry an instruction. In
 * the text for the model, control and format characters such as bidi marks show as escapes, so nothing hides in it.
 */
final class Answer
{
    public const string UNTRUSTED = 'untrusted_text';

    private const string FIXED = '/^(?:[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}'
        .'|\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?(?:Z|[+-]\d{2}:\d{2})?)?'
        .'|-?\d{1,40}(?:\.\d{1,40})?|[A-Z]{3}|(?:user|ai|system):(?:[a-z]{1,20}-)?\d{1,20}|[0-9a-f]{32,128})$/D';

    /** @return array<string, mixed> */
    public static function of(Output $output, string $tool, string $language): array
    {
        $structured = (object) self::plain($output);

        return [
            'content' => [
                ['type' => 'text', 'text' => __('openbalans--mcp::messages.done', ['tool' => $tool], $language)],
                ['type' => 'text', 'text' => self::visible(json_encode($structured, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))],
            ],
            'structuredContent' => $structured,
            'isError' => false,
        ];
    }

    /**
     * Its code and our own words for it, never a trace.
     *
     * @return array<string, mixed>
     */
    public static function refused(Refused $refused, string $language): array
    {
        $message = self::message($refused->refusal, $language);

        return [
            'content' => [['type' => 'text', 'text' => "{$message} ({$refused->refusal})"]],
            'structuredContent' => ['refusal' => $refused->refusal, 'message' => $message, 'fields' => (object) $refused->fields],
            'isError' => true,
        ];
    }

    /** @return array<string, mixed> */
    public static function unknown(string $callId, string $language): array
    {
        $message = __('openbalans--mcp::messages.outcome_unknown', ['call' => $callId], $language);

        return [
            'content' => [['type' => 'text', 'text' => "{$message} (outcome_unknown)"]],
            'structuredContent' => ['refusal' => 'outcome_unknown', 'message' => $message, 'call' => $callId],
            'isError' => true,
        ];
    }

    private static function message(string $refusal, string $language): string
    {
        foreach (["openbalans--mcp::messages.refusals.{$refusal}", "openbalans::refusals.{$refusal}"] as $key) {
            $message = __($key, locale: $language);

            if ($message !== $key && is_string($message)) {
                return $message;
            }
        }

        return (string) __('openbalans--mcp::messages.refused', locale: $language);
    }

    /** Inside JSON, where such a character can only be part of a string, an escape keeps the JSON valid. */
    private static function visible(string $json): string
    {
        return (string) preg_replace_callback('/[\p{Cc}\p{Cf}]/u', fn (array $character): string => implode('', array_map(
            fn (string $unit): string => '\\u'.bin2hex($unit),
            str_split(mb_convert_encoding($character[0], 'UTF-16BE', 'UTF-8'), 2),
        )), $json);
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            is_object($value) => array_map(self::plain(...), get_object_vars($value)),
            is_array($value) => array_map(self::plain(...), $value),
            is_string($value) => preg_match(self::FIXED, $value) === 1 ? $value : [self::UNTRUSTED => $value],
            default => $value,
        };
    }
}
