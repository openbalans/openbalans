<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Illuminate\Support\Collection;
use Openbalans\Core\Ledger\Models\JournalLine;

/** The rounding of the lines of one entry, per currency: at most one line takes the rest (LED-4, ADR-0014). */
final class RateMargin
{
    /** @var array<array-key, int> per currency */
    private readonly array $lines;

    /** @var array<string, true> */
    private array $rests = [];

    /** @param  Collection<int, JournalLine>  $lines */
    public function __construct(Collection $lines)
    {
        $this->lines = $lines->where('amount', '!==', 0)->countBy('currency')->all();
    }

    /** Call it once per line, in order, so the second line that takes a rest in a currency is the one refused. */
    public function allows(JournalLine $line): bool
    {
        $fit = RateRules::fit($line, $this->lines[$line->currency] ?? 0);

        if ($fit === RateFit::TakesRest && ! isset($this->rests[$line->currency])) {
            $this->rests[$line->currency] = true;

            return true;
        }

        return $fit === RateFit::Rounded;
    }
}
