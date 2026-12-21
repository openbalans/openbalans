<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Ledger\Models\JournalSequence;

/** Numbers without gaps, per journal and fiscal year (LED-7). Its lock comes right after the administration and the checksum chain (ADR-0008). */
final class NumberSeries
{
    /** The number is taken when the transaction commits, so a posting that fails leaves no gap. */
    public static function next(JournalEntry $entry): int
    {
        $series = JournalSequence::query()->lockForUpdate()
            ->firstOrNew(['journal_id' => $entry->journal_id, 'fiscal_year_id' => $entry->fiscal_year_id], ['last_number' => 0]);
        $series->fill(['last_number' => $series->last_number + 1])->save();

        return $series->last_number;
    }
}
