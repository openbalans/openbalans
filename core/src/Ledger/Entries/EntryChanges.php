<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Ledger\Models\JournalLine;

use function array_filter;
use function array_keys;
use function array_values;
use function hash;
use function implode;
use function json_encode;

/** Tells the log what an entry held before and after, with each line as one text (AUD-1). */
final class EntryChanges
{
    /** @return array<string, string|null> */
    public static function describe(JournalEntry $entry): array
    {
        $values = [
            'journal' => $entry->journal->code,
            'entry_date' => $entry->entry_date,
            'document_date' => $entry->document_date,
            'description' => $entry->description,
            // Apart, because a type and an id read as one text can pass for a bank account number, which the log masks.
            'source_type' => $entry->source_type,
            'source_id' => $entry->source_id,
            'source_version' => "{$entry->source_version} {$entry->source_part}",
            'rule' => $entry->rule_code === null ? null : "{$entry->rule_code} {$entry->rule_version}",
        ];

        foreach ($entry->lines as $line) {
            $values["line_{$line->line_no}"] = self::line($line);
        }

        return $values;
    }

    /**
     * What the entry holds, so that posting it can prove it is still what a person saw (AI-1). Number, status and approval
     * stay out, so it is the same before and after posting, and a retry of the posting is recognised (API-3).
     */
    public static function fingerprint(JournalEntry $entry): string
    {
        // Uuids, because a code can be given to another account in between, and arrays, so no text can pass for another field.
        return hash('sha256', json_encode([
            $entry->journal->uuid, $entry->entry_date, $entry->document_date, $entry->description,
            $entry->source_type, $entry->source_id, $entry->source_version, $entry->source_part, $entry->rule_code, $entry->rule_version,
            array_values($entry->lines->sortBy('line_no')->map(fn (JournalLine $line): array => [
                $line->line_no, $line->account->uuid, $line->line_kind->value, $line->amount, $line->currency, $line->base_amount,
                $line->rate, $line->rate_basis?->value, $line->rate_date, $line->rate_source, $line->description,
            ])->all()),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, string|null>  $old
     * @param  array<string, string|null>  $new
     */
    public static function log(Changes $changes, JournalEntry $entry, array $old, array $new): void
    {
        $changes->of('journal_entry', $entry->uuid);

        foreach (array_keys([...$old, ...$new]) as $field) {
            if (($old[$field] ?? null) !== ($new[$field] ?? null)) {
                $changes->changed($field, $old[$field] ?? null, $new[$field] ?? null);
            }
        }
    }

    private static function line(JournalLine $line): string
    {
        return implode(', ', array_filter([
            "{$line->account->code} {$line->line_kind->value} {$line->currency} {$line->amount} / {$line->base_amount}",
            $line->rate === null ? null : "{$line->rate} {$line->rate_basis?->value} {$line->rate_date} {$line->rate_source}",
            $line->description,
        ], fn (?string $part): bool => $part !== null));
    }
}
