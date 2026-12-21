<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\FiscalYears\CreateFiscalYear;
use Openbalans\Core\Ledger\Actions\FiscalYears\DeleteLastFiscalYear;
use Openbalans\Core\Ledger\Actions\FiscalYears\FiscalYearOutput;
use Openbalans\Core\Ledger\Actions\FiscalYears\PeriodOutput;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Ledger\KeepsBooks;
use Tests\Support\LedgerRows;

pest()->use(KeepsBooks::class);

beforeEach(fn () => $this->setUpBooks());

it('behaves the same through every entry point (ARC-2)', function (): void {
    $december = $this->year('2025-12-01', '2025-12-31');
    app(CurrentAdministration::class)->set($this->a->id);

    SameEverywhere::prove(CreateFiscalYear::class, ['startsOn' => '2026-01-01', 'endsOn' => '2026-02-28'], new FiscalYearOutput(
        '', '2026', '2026-01-01', '2026-02-28', [new PeriodOutput(1, '2026-01-01', '2026-01-31'), new PeriodOutput(2, '2026-02-01', '2026-02-28')], null,
    ), generated: ['id']);
    SameEverywhere::prove(CreateFiscalYear::class, ['startsOn' => '2026-01-02', 'endsOn' => '2026-12-31'], new Refused(
        LedgerRefusal::FISCAL_YEAR_DOES_NOT_CONNECT, ['startsOn' => LedgerRefusal::FISCAL_YEAR_DOES_NOT_CONNECT],
    ));
    SameEverywhere::prove(DeleteLastFiscalYear::class, ['fiscalYear' => $december->id], $december);
});

it('divides a year into calendar months and logs it (AUD-1)', function (): void {
    $year = $this->year('2028-01-01', '2028-12-31');

    expect(array_map(fn (PeriodOutput $period): string => "{$period->number} {$period->startsOn} {$period->endsOn}", $year->periods))->toBe([
        '1 2028-01-01 2028-01-31', '2 2028-02-01 2028-02-29', '3 2028-03-01 2028-03-31', '4 2028-04-01 2028-04-30',
        '5 2028-05-01 2028-05-31', '6 2028-06-01 2028-06-30', '7 2028-07-01 2028-07-31', '8 2028-08-01 2028-08-31',
        '9 2028-09-01 2028-09-30', '10 2028-10-01 2028-10-31', '11 2028-11-01 2028-11-30', '12 2028-12-01 2028-12-31',
    ])->and($this->lastLogged())->toBe(['fiscal_years.create', 'fiscal_year', $year->id, [
        'starts_on' => ['old' => null, 'new' => '2028-01-01'], 'ends_on' => ['old' => null, 'new' => '2028-12-31'],
    ]])->and(DB::table('periods')->where('fiscal_year_id', DB::table('fiscal_years')->value('id'))->whereNull('closed_at')->count())->toBe(12);
});

it('has part months only at the start and the end', function (): void {
    $year = $this->year('2026-03-15', '2026-06-10');

    expect($year->periods)->toEqual([
        new PeriodOutput(1, '2026-03-15', '2026-03-31'), new PeriodOutput(2, '2026-04-01', '2026-04-30'),
        new PeriodOutput(3, '2026-05-01', '2026-05-31'), new PeriodOutput(4, '2026-06-01', '2026-06-10'),
    ])->and($this->year('2026-06-11', '2026-06-11')->periods)->toEqual([new PeriodOutput(1, '2026-06-11', '2026-06-11')]);
});

it('takes a broken fiscal year', function (): void {
    $year = $this->year('2026-07-01', '2027-06-30');

    expect([$year->label, count($year->periods), $year->warning])->toBe(['2026-2027', 12, null])
        ->and([$year->periods[0]->startsOn, $year->periods[11]->endsOn])->toBe(['2026-07-01', '2027-06-30']);
});

it('deletes the last fiscal year with its periods, and logs it (AUD-1)', function (): void {
    $first = $this->year('2025-01-01', '2025-12-31');
    $last = $this->year('2026-01-01', '2026-11-30');

    expect($this->ask($this->bram, DeleteLastFiscalYear::class, ['fiscalYear' => strtoupper($last->id)]))->toEqual($last)
        ->and($this->lastLogged())->toBe(['fiscal_years.delete_last', 'fiscal_year', $last->id, [
            'starts_on' => ['old' => '2026-01-01', 'new' => null], 'ends_on' => ['old' => '2026-11-30', 'new' => null],
        ]])
        ->and(DB::table('fiscal_years')->pluck('uuid')->all())->toBe([$first->id])
        ->and(DB::table('periods')->count())->toBe(12)
        ->and($this->year('2026-01-01', '2026-12-31')->label)->toBe('2026');
});

it('deletes no year before the last one', function (): void {
    $first = $this->year('2025-01-01', '2025-12-31');
    $this->year('2026-01-01', '2026-12-31');

    expect($this->refusedWith(DeleteLastFiscalYear::class, ['fiscalYear' => $first->id]))->toBe([LedgerRefusal::FISCAL_YEAR_NOT_LAST, ['fiscalYear' => LedgerRefusal::FISCAL_YEAR_NOT_LAST]])
        ->and(DB::table('fiscal_years')->count())->toBe(2);
});

it('keeps a year with a closed period or an entry, also a draft (LED-8)', function (Closure $use): void {
    $year = $this->year('2026-01-01', '2026-12-31');
    $use($this->a->id, (int) DB::table('periods')->min('id'));

    expect($this->refusedWith(DeleteLastFiscalYear::class, ['fiscalYear' => $year->id]))->toBe([LedgerRefusal::FISCAL_YEAR_IN_USE, ['fiscalYear' => LedgerRefusal::FISCAL_YEAR_IN_USE]])
        ->and(DB::table('periods')->count())->toBe(12);
})->with([
    'closed' => [fn (int $administration, int $period) => DB::table('periods')->where('id', $period)->update(['closed_at' => '2026-02-01 12:00:00'])],
    'draft' => [fn (int $administration, int $period): int => LedgerRows::draft($period, values: ['administration_id' => $administration])],
]);

it('gives a long first year 16 periods, a label with both years and a warning', function (): void {
    $year = $this->year('2026-09-01', '2027-12-31');

    expect([count($year->periods), $year->label, $year->warning])->toBe([16, '2026-2027', 'longer_than_twelve_months']);
});

it('warns above twelve months and refuses more than 24', function (string $start, string $twelve, string $twentyFour): void {
    $dayAfter = fn (string $date): string => date('Y-m-d', strtotime("{$date} +1 day"));

    expect($this->year($start, $twelve)->warning)->toBeNull()
        ->and($this->year($start, $dayAfter($twelve), $this->b->id)->warning)->toBe('longer_than_twelve_months');

    DB::table('periods')->delete();
    DB::table('fiscal_years')->delete();

    expect($this->refusedWith(CreateFiscalYear::class, ['startsOn' => $start, 'endsOn' => $dayAfter($twentyFour)]))->toBe([LedgerRefusal::FISCAL_YEAR_TOO_LONG, ['endsOn' => LedgerRefusal::FISCAL_YEAR_TOO_LONG]])
        ->and($this->year($start, $twentyFour)->warning)->toBe('longer_than_twelve_months');
})->with([
    'calendar year' => ['2026-01-01', '2026-12-31', '2027-12-31'],
    'halfway a month' => ['2026-04-15', '2027-04-14', '2028-04-14'],
    'from a leap day' => ['2028-02-29', '2029-02-28', '2030-02-28'],
]);

it('connects every year to the last one, without a gap or overlap', function (string $start): void {
    $this->year('2025-01-01', '2025-12-31');
    $this->year('2026-01-01', '2026-12-31');

    expect($this->refusedWith(CreateFiscalYear::class, ['startsOn' => $start, 'endsOn' => '2027-12-31']))->toBe([LedgerRefusal::FISCAL_YEAR_DOES_NOT_CONNECT, ['startsOn' => LedgerRefusal::FISCAL_YEAR_DOES_NOT_CONNECT]])
        ->and($this->year('2027-01-01', '2027-12-31')->label)->toBe('2027');
})->with(['gap' => '2027-01-02', 'overlap' => '2026-12-31', 'the same year' => '2026-01-01']);

it('takes only dates that exist, in order', function (string $start, string $end, array $fields): void {
    expect($this->refusedWith(CreateFiscalYear::class, ['startsOn' => $start, 'endsOn' => $end]))->toBe([Refused::INVALID_INPUT, $fields]);
})->with([
    'no leap year' => ['2026-01-01', '2026-02-29', ['endsOn' => 'invalid']],
    'Dutch notation' => ['01-01-2026', '31-12-2026', ['startsOn' => 'invalid', 'endsOn' => 'invalid']],
    'before databases count' => ['0026-01-01', '0026-12-31', ['startsOn' => 'invalid', 'endsOn' => 'invalid']],
    'words' => ['tomorrow', '2026-12-31', ['startsOn' => 'invalid']],
    'ends before it starts' => ['2026-01-02', '2026-01-01', ['endsOn' => 'before_start']],
]);

it('keeps the books in euro only', function (): void {
    DB::table('administrations')->where('id', $this->a->id)->update(['base_currency' => 'USD']);

    expect($this->refusedWith(CreateFiscalYear::class, ['startsOn' => '2026-01-01', 'endsOn' => '2026-12-31']))->toBe([LedgerRefusal::BASE_CURRENCY_NOT_SUPPORTED, []]);
});

it('lets only a bookkeeper and an owner create or delete a year (API-2)', function (): void {
    $year = $this->year('2025-01-01', '2025-12-31');

    expect($this->refusal(fn () => $this->ask($this->cas, DeleteLastFiscalYear::class, ['fiscalYear' => $year->id]))->refusal)->toBe(Refused::FORBIDDEN)
        ->and($this->refusal(fn () => $this->ask($this->cas, CreateFiscalYear::class, ['startsOn' => '2026-01-01', 'endsOn' => '2026-12-31']))->refusal)->toBe(Refused::FORBIDDEN);
});
