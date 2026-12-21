<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger;

use Carbon\CarbonImmutable;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Models\FiscalYear;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Ledger\Models\Period;

use function array_filter;
use function count;
use function in_array;
use function min;
use function str_replace;
use function strtolower;

final readonly class FiscalYears
{
    public function __construct(private LedgerLock $ledger) {}

    public function create(string $startsOn, string $endsOn): FiscalYear
    {
        // From the first period on, the database no longer lets the base currency change (ADR-0002).
        if ($this->ledger->administration()->base_currency !== 'EUR') {
            throw new Refused(LedgerRefusal::BASE_CURRENCY_NOT_SUPPORTED);
        }

        $this->checkDates($startsOn, $endsOn);
        $last = FiscalYear::query()->latest('ends_on')->first();

        if ($last instanceof FiscalYear && new CarbonImmutable($last->ends_on)->addDay()->toDateString() !== $startsOn) {
            throw LedgerRefusal::of(LedgerRefusal::FISCAL_YEAR_DOES_NOT_CONNECT, 'startsOn');
        }

        $year = new FiscalYear(['starts_on' => $startsOn, 'ends_on' => $endsOn]);

        if ($year->isLongerThan(years: 2)) {
            throw LedgerRefusal::of(LedgerRefusal::FISCAL_YEAR_TOO_LONG, 'endsOn');
        }

        $year->fill(['number_prefix' => $this->numberPrefix($year)])->save();
        $year->periods()->createMany($this->months($startsOn, $endsOn));

        return $year;
    }

    /** Repairs a typing error, so only while nothing happened in it. */
    public function deleteLast(string $uuid): FiscalYear
    {
        $this->ledger->administration();
        $year = FiscalYear::query()->with('periods')->where('uuid', strtolower($uuid))->firstOrFail();

        if (FiscalYear::query()->where('starts_on', '>', $year->starts_on)->exists()) {
            throw LedgerRefusal::of(LedgerRefusal::FISCAL_YEAR_NOT_LAST, 'fiscalYear');
        }

        if ($year->periods->contains(fn (Period $period): bool => $period->closed_at !== null)
            || JournalEntry::query()->whereIn('period_id', $year->periods->modelKeys())->exists()) {
            throw LedgerRefusal::of(LedgerRefusal::FISCAL_YEAR_IN_USE, 'fiscalYear');
        }

        Period::query()->whereKey($year->periods->modelKeys())->delete();
        $year->delete();

        return $year;
    }

    private function checkDates(string $startsOn, string $endsOn): void
    {
        $fields = array_filter(['startsOn' => Day::exists($startsOn) ? null : 'invalid', 'endsOn' => Day::exists($endsOn) ? null : 'invalid']);

        if ($fields === [] && $endsOn < $startsOn) {
            $fields = ['endsOn' => 'before_start'];
        }

        if ($fields !== []) {
            throw new Refused(Refused::INVALID_INPUT, $fields);
        }
    }

    /**
     * 2026, or 2026/2027 for a year that crosses the calendar. A second year with the same label becomes 2026.2. Never a dash,
     * so it cannot be taken for a part of the code of a journal that follows it (LED-7).
     */
    private function numberPrefix(FiscalYear $year): string
    {
        $label = str_replace('-', '/', $year->label());
        $taken = FiscalYear::query()->pluck('number_prefix')->all();
        $prefix = $label;

        for ($i = 2; in_array($prefix, $taken, true); $i++) {
            $prefix = "{$label}.{$i}";
        }

        return $prefix;
    }

    /** @return list<array{number: int, starts_on: string, ends_on: string}> calendar months, with a part of one at the start or end */
    private function months(string $startsOn, string $endsOn): array
    {
        $months = [];

        for ($start = $startsOn; $start <= $endsOn; $start = new CarbonImmutable($end)->addDay()->toDateString()) {
            $end = min(new CarbonImmutable($start)->endOfMonth()->toDateString(), $endsOn);
            $months[] = ['number' => count($months) + 1, 'starts_on' => $start, 'ends_on' => $end];
        }

        return $months;
    }
}
