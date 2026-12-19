<?php

declare(strict_types=1);

namespace Openbalans\Ledger;

use Carbon\CarbonImmutable;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Ledger\Actions\LedgerRefusal;
use Openbalans\Ledger\Models\FiscalYear;
use Openbalans\Ledger\Models\JournalEntry;
use Openbalans\Ledger\Models\Period;

use function array_filter;
use function checkdate;
use function count;
use function min;
use function preg_match;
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

        $year->save();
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
        $fields = array_filter(['startsOn' => $this->isDate($startsOn) ? null : 'invalid', 'endsOn' => $this->isDate($endsOn) ? null : 'invalid']);

        if ($fields === [] && $endsOn < $startsOn) {
            $fields = ['endsOn' => 'before_start'];
        }

        if ($fields !== []) {
            throw new Refused(Refused::INVALID_INPUT, $fields);
        }
    }

    private function isDate(string $date): bool
    {
        return preg_match('/^([12]\d{3})-(\d{2})-(\d{2})$/D', $date, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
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
