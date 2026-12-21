<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Accounts\AccountOutput;
use Openbalans\Core\Ledger\Actions\Accounts\ListAccounts;
use Openbalans\Core\Ledger\Actions\Accounts\RgsCodeOutput;
use Openbalans\Core\Ledger\Actions\Journals\JournalOutput;
use Openbalans\Core\Ledger\Actions\Journals\ListJournals;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Actions\SetUpLedger;
use Openbalans\Core\Ledger\Actions\SetUpLedgerOutput;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Ledger\KeepsBooks;

pest()->use(KeepsBooks::class);

beforeEach(function (): void {
    $this->setUpBooks();
    $this->input = fn (string $legalForm = 'sole_trader'): array => ['legalForm' => $legalForm, 'startsOn' => '2026-01-01', 'endsOn' => '2026-12-31'];
    $this->chart = fn (): array => array_column($this->ask($this->bram, ListAccounts::class)->accounts, null, 'code');
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    app(CurrentAdministration::class)->set($this->a->id);

    SameEverywhere::prove(SetUpLedger::class, ($this->input)(), new SetUpLedgerOutput(50, 6, '2026', 12, null));
});

it('gives a new administration its chart, journals and first year, and logs it (AUD-1)', function (string $legalForm, int $count, array $own): void {
    $this->ask($this->bram, SetUpLedger::class, ($this->input)($legalForm));
    expect($this->lastLogged())->toBe(['ledger.set_up', 'administration', (string) $this->a->id, [
        'legal_form' => ['old' => null, 'new' => $legalForm], 'accounts' => ['old' => 0, 'new' => $count],
        'journals' => ['old' => 0, 'new' => 6], 'starts_on' => ['old' => null, 'new' => '2026-01-01'], 'ends_on' => ['old' => null, 'new' => '2026-12-31'],
        'language' => ['old' => null, 'new' => 'nl'], 'rgs_version' => ['old' => null, 'new' => '3.9'],
    ]]);

    $chart = ($this->chart)();
    $isOwn = fn (AccountOutput $account): bool => in_array($account->name, $own, true);

    expect($chart)->toHaveCount($count)
        ->and(array_values(array_map(fn (AccountOutput $account): string => $account->name, array_filter($chart, $isOwn))))->toBe($own)
        ->and(DB::table('administrations')->where('id', $this->a->id)->value('legal_form'))->toBe($legalForm)
        ->and(DB::table('periods')->count())->toBe(12);
})->with([
    'sole trader' => ['sole_trader', 50, ['Ondernemingsvermogen', 'Privé-opnamen', 'Privé-stortingen']],
    'private limited company' => ['private_limited_company', 58, [
        'Aandelenkapitaal', 'Agio', 'Overige reserves', 'Resultaat boekjaar', 'Nettolonen', 'Loonheffing', 'Te betalen vennootschapsbelasting',
        'Te betalen dividend', 'Lonen', 'Sociale lasten', 'Vennootschapsbelasting resultaat',
    ]],
]);

// Not read from chart.php. Number, name and RGS code come from the requirements. The type and normal side are our own reading,
// judged by a reviewer and still to be confirmed against RGS.
$shared = [
    '200 Inventaris BMvaBeiVvp asset debit', '210 Cumulatieve afschrijving inventaris BMvaBeiCae asset credit', '220 Vervoermiddelen BMvaTevVvp asset debit', '230 Cumulatieve afschrijving vervoermiddelen BMvaTevCae asset credit',
    '1000 Kas BLimKasKas asset debit', '1100 Bank BLimBanRba asset debit', '1110 Bank USD BLimBanRba asset debit', '1180 Kruisposten BLimKruSto asset debit',
    '1190 Valutawissel BSchTusTov liability credit', '1300 Debiteuren BVorDebHad asset debit', '1390 Herwaardering debiteuren BVorDebHad asset debit', '1400 Vooruitbetaald BVorOvaVof asset debit', '1410 Overige vorderingen BVorOvrOvk asset debit',
    '800 Leningen BLasSakLvl liability credit', '1500 Btw 21% BSchBepBla liability credit', '1510 Btw 9% BSchBepBlv liability credit', '1520 Voorbelasting BSchBepBoo liability debit',
    '1590 Btw-afrekening BSchBepBtw liability credit', '1600 Crediteuren BSchCreHac liability credit', '1690 Herwaardering crediteuren BSchCreHac liability credit', '1700 Overige schulden BSchOvsOvs liability credit',
    '1710 Nog te betalen BSchOpaOop liability credit', '1790 Vraagposten BSchTusTov liability credit',
    '8000 Omzet diensten 21% WOmzNodOdh revenue credit', '8010 Omzet diensten 9% WOmzNodOdl revenue credit', '8100 Omzet goederen 21% WOmzNohOlh revenue credit', '8110 Omzet goederen 9% WOmzNohOlv revenue credit',
    '8020 Omzet diensten EU WOmzNodOdi revenue credit', '8120 Omzet goederen EU WOmzNohOli revenue credit', '8030 Omzet goederen buiten EU WOmzNohOln revenue credit', '8900 Overige opbrengsten WOvbOvoOvo revenue credit',
    '7000 Inkoopwaarde WKprInhInh expense debit', '7100 Uitbesteed werk WKprKuwKuw expense debit',
    '4100 Huisvesting WBedHuiOhv expense debit', '4200 Vervoerskosten WBedAutOak expense debit', '4300 Afschrijvingskosten inventaris WAfsAmvBei expense debit', '4310 Afschrijvingskosten vervoermiddelen WAfsAmvTev expense debit',
    '4400 Verkoopkosten WBedVkkOvr expense debit', '4500 Kantoorkosten WBedKanOka expense debit', '4900 Algemene kosten WBedAlkOal expense debit', '4910 Betalingsverschillen WBedAdlBet expense debit', '4920 Bankkosten WBedAlkOal expense debit',
    '9000 Rentelasten WFbeRlsRef expense debit', '9010 Rentebaten WFbeRlmRlm revenue credit', '9100 Koersresultaat ongerealiseerd WFbeWisWil expense debit', '9110 Koersverlies gerealiseerd WFbeWisWil expense debit', '9120 Koerswinst gerealiseerd WFbeWisWis revenue credit',
];
$own = [
    'sole_trader' => [
        '500 Ondernemingsvermogen BEivKapOnd equity credit', '530 Privé-opnamen BEivKapPro equity debit', '540 Privé-stortingen BEivKapPrs equity credit',
    ],
    'private_limited_company' => [
        '500 Aandelenkapitaal BEivGokGea equity credit', '510 Agio BEivAgiAgi equity credit', '520 Overige reserves BEivOvrOrs equity credit', '590 Resultaat boekjaar BEivOreRvh equity credit',
        '1720 Nettolonen BSchSalNet liability credit', '1730 Loonheffing BSchBepLhe liability credit', '1740 Te betalen vennootschapsbelasting BSchBepVpb liability credit', '1750 Te betalen dividend BSchOvsTbd liability credit',
        '4000 Lonen WPerLesLon expense debit', '4010 Sociale lasten WPerSolPsv expense debit', '9500 Vennootschapsbelasting resultaat WBelBgrBgr expense debit',
    ],
];

it('has exactly the chart of the requirements', function (string $legalForm) use ($shared, $own): void {
    $this->ask($this->bram, SetUpLedger::class, ($this->input)($legalForm));
    $rows = array_map(
        fn (AccountOutput $account): string => "{$account->code} {$account->name} {$account->rgsCodes[0]->code} {$account->type->value} {$account->normalSide->value}",
        array_values(($this->chart)()),
    );

    expect($rows)->toEqualCanonicalizing([...$shared, ...$own[$legalForm]])
        ->and(array_unique(array_map(fn (AccountOutput $account): int => count($account->rgsCodes), ($this->chart)())))->toHaveCount(1)
        ->and(array_unique(array_map(fn (AccountOutput $account): string => $account->rgsCodes[0]->version, ($this->chart)())))->toHaveCount(1);
})->with(['sole_trader', 'private_limited_company']);

it('gives every account a name of its own, in both languages', function (string $legalForm, string $language): void {
    app()->setLocale($language);
    $this->ask($this->bram, SetUpLedger::class, ($this->input)($legalForm));
    $names = array_map(fn (AccountOutput $account): string => mb_strtolower($account->name), ($this->chart)());

    expect(array_diff_key($names, array_unique($names)))->toBe([])
        ->and(json_decode((string) $this->logged()->firstWhere('action', 'ledger.set_up')->changes, true)['language']['new'])->toBe($language);
})->with(['sole_trader', 'private_limited_company'])->with(['nl', 'en']);

it('makes a journal of every type, for the bank and the cash account', function (): void {
    $this->ask($this->bram, SetUpLedger::class, ($this->input)());
    $chart = ($this->chart)();
    $journals = array_map(
        fn (JournalOutput $journal): array => [$journal->code, $journal->name, $journal->type->value, $journal->account, $journal->currency],
        $this->ask($this->bram, ListJournals::class)->journals,
    );

    expect($journals)->toBe([
        ['BEG', 'Beginbalans', 'opening', null, null], ['BNK', 'Bank', 'bank', $chart['1100']->id, 'EUR'], ['INK', 'Inkoop', 'purchase', null, null],
        ['KAS', 'Kas', 'cash', $chart['1000']->id, 'EUR'], ['MEM', 'Memoriaal', 'general', null, null], ['VRK', 'Verkoop', 'sales', null, null],
    ]);
});

it('stores the names in the language of that moment', function (): void {
    app()->setLocale('en');
    $this->ask($this->bram, SetUpLedger::class, ($this->input)());
    app()->setLocale('nl');

    expect(($this->chart)()['1300']->name)->toBe('Trade receivables')
        ->and(($this->chart)()['1300']->rgsCodes)->toEqual([new RgsCodeOutput('3.9', 'BVorDebHad')])
        ->and($this->ask($this->bram, ListJournals::class)->journals[5]->name)->toBe('Sales');
});

it('has every name in Dutch and English', function (string $group, int $count): void {
    [$dutch, $english] = array_map(fn (string $locale): array => Lang::get("openbalans::{$group}", [], $locale, false), ['nl', 'en']);

    expect($dutch)->toHaveCount($count)
        ->and(array_keys($english))->toBe(array_keys($dutch))
        ->and(array_filter([...$dutch, ...$english], fn (string $name): bool => trim($name) === ''))->toBe([]);
})->with([['accounts', 61], ['journals', 6]]);

it('warns about a long first year', function (): void {
    $output = $this->ask($this->bram, SetUpLedger::class, [...($this->input)(), 'startsOn' => '2025-09-01']);

    expect($output)->toEqual(new SetUpLedgerOutput(50, 6, '2025-2026', 16, 'longer_than_twelve_months'));
});

it('sets up only an empty ledger', function (Closure $start): void {
    $start->call($this);
    $before = $this->booksOf($this->a->id);

    expect($this->refusedWith(SetUpLedger::class, ($this->input)()))->toBe([LedgerRefusal::ALREADY_SET_UP, []])
        ->and($this->booksOf($this->a->id))->toBe($before);
})->with([
    'set up' => [fn () => $this->ask($this->bram, SetUpLedger::class, ($this->input)())],
    'an account' => [fn () => $this->account()],
    'a journal' => [fn () => $this->journal()],
    'a fiscal year' => [fn () => $this->year('2025-01-01', '2025-12-31')],
]);

it('stores nothing when the first year is refused', function (): void {
    $before = $this->booksOf($this->a->id);

    expect($this->refusedWith(SetUpLedger::class, [...($this->input)(), 'endsOn' => '2028-01-01']))->toBe([LedgerRefusal::FISCAL_YEAR_TOO_LONG, ['endsOn' => LedgerRefusal::FISCAL_YEAR_TOO_LONG]])
        ->and($this->booksOf($this->a->id))->toBe($before)
        ->and(DB::table('administrations')->where('id', $this->a->id)->value('legal_form'))->toBeNull();
});

it('lets only a bookkeeper and an owner set up the ledger (API-2)', function (): void {
    expect($this->refusal(fn () => $this->ask($this->cas, SetUpLedger::class, ($this->input)()))->refusal)->toBe(Refused::FORBIDDEN);
});
