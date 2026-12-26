<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\EntryOutput;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\Entries\GetEntry;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\Entries\UpdateDraftEntry;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Ledger\KeepsEntries;

pest()->use(KeepsEntries::class);

beforeEach(fn () => $this->setUpEntries());

it('posts on the screen only, and is refused the same way elsewhere (ARC-2, AI-1, MCP-3)', function (): void {
    $this->travelTo('2026-02-01 12:00:00');
    $draft = $this->draft();
    app(CurrentAdministration::class)->set($this->a->id);

    SameEverywhere::prove(PostEntry::class, $this->postInput($draft), new EntryOutput(...[
        ...get_object_vars($draft), 'status' => EntryStatus::Final, 'number' => '2026-MEM-00001', 'approvedBy' => 'user:1', 'postedAt' => '2026-02-01T12:00:00Z',
    ]));
});

it('never lets AI post, whatever was granted (AI-1)', function (): void {
    $draft = $this->draft();
    $this->grant(...Permission::cases());
    $ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, (string) $this->bram->id));

    foreach ([EntryPoint::Mcp, EntryPoint::Screen, EntryPoint::Job] as $entryPoint) {
        expect($this->refusal(fn () => $this->act(PostEntry::class, $this->postInput($draft), entryPoint: $entryPoint, requester: $ai))->refusal)->toBe(Refused::NEEDS_CONFIRMATION);
    }
});

it('gives a number and a moment, and logs who approved (LED-7, AUD-1)', function (): void {
    $this->travelTo('2026-02-01 12:00:00.750');
    $draft = $this->ask($this->cas, DraftEntry::class, $this->entryInput());
    $entry = $this->ask($this->anna, PostEntry::class, ['entry' => strtoupper($draft->id), 'seen' => $draft->fingerprint]);

    expect([$entry->status, $entry->number, $entry->postedAt])->toBe([EntryStatus::Final, '2026-MEM-00001', '2026-02-01T12:00:00Z'])
        ->and([$entry->origin->createdBy, $entry->approvedBy])->toBe(["user:{$this->cas->id}", "user:{$this->anna->id}"])
        ->and($entry->lines)->toEqual($draft->lines)
        ->and($this->lastLogged())->toBe(['entries.post', 'journal_entry', $draft->id, [
            'status' => ['old' => 'draft', 'new' => 'final'], 'number' => ['old' => null, 'new' => '2026-MEM-00001'],
        ]]);
});

it('posts an entry once (LED-2)', function (): void {
    $entry = $this->posted();

    expect($this->refusedWith(PostEntry::class, ['entry' => $entry->id, 'seen' => str_repeat('0', 64)]))->toBe([LedgerRefusal::ENTRY_IS_FINAL, ['entry' => LedgerRefusal::ENTRY_IS_FINAL]])
        ->and((int) DB::table('journal_sequences')->value('last_number'))->toBe(1);
});

it('posts only what the person saw, so a change in between is refused (AI-1)', function (): void {
    $this->grant(Permission::Propose, Permission::Post);
    $draft = $this->draft();
    $ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, (string) $this->bram->id));
    $changed = $this->act(UpdateDraftEntry::class, ['entry' => $draft->id, ...$this->entryInput(['description' => 'Anders'])], entryPoint: EntryPoint::Mcp, requester: $ai);

    expect($changed->fingerprint)->not->toBe($draft->fingerprint)
        ->and($this->refusedWith(PostEntry::class, $this->postInput($draft)))->toBe([LedgerRefusal::ENTRY_CHANGED_SINCE_SEEN, ['seen' => LedgerRefusal::ENTRY_CHANGED_SINCE_SEEN]])
        ->and([DB::table('journal_entries')->value('status'), DB::table('journal_sequences')->count()])->toBe(['draft', 0])
        ->and($this->ask($this->bram, PostEntry::class, $this->postInput($changed))->number)->toBe('2026-MEM-00001');
});

it('sees a swap of account codes as a change (AI-1)', function (): void {
    $this->grant(Permission::Propose, Permission::Post);
    $draft = $this->draft();
    $ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, (string) $this->bram->id));
    $code = fn (string $from, string $to): int => DB::table('accounts')->where('administration_id', $this->a->id)->where('code', $from)->update(['code' => $to]);
    $other = $this->accountId('4400');
    $code('4500', '4599');
    $code('4400', '4500');
    $lines = $this->entryInput()['lines'];
    $lines[0]['account'] = $other;
    $changed = $this->act(UpdateDraftEntry::class, ['entry' => $draft->id, ...$this->entryInput(['lines' => $lines])], entryPoint: EntryPoint::Mcp, requester: $ai);

    expect($changed->lines[0]->accountCode)->toBe($draft->lines[0]->accountCode)
        ->and($changed->fingerprint)->not->toBe($draft->fingerprint)
        ->and($this->refusedWith(PostEntry::class, $this->postInput($draft))[0])->toBe(LedgerRefusal::ENTRY_CHANGED_SINCE_SEEN);
});

it('tells a description apart from the rate it mimics (AI-1)', function (): void {
    $line = ['account' => $this->accountId('9110'), 'amount' => 0, 'baseAmount' => 951, 'currency' => 'USD', 'kind' => 'exchange_difference'];
    $rate = ['rate' => '1.07', 'rateBasis' => 'foreign_per_base', 'rateDate' => '2026-01-15', 'rateSource' => 'ecb'];
    $draft = $this->draft(['lines' => [[...$line, ...$rate]]]);
    $changed = $this->ask($this->bram, UpdateDraftEntry::class, ['entry' => $draft->id, ...$this->entryInput(['lines' => [[...$line, 'description' => '1.07 foreign_per_base 2026-01-15 ecb']]])]);

    expect($changed->fingerprint)->not->toBe($draft->fingerprint);
});

it('takes the fingerprint the person saw in capitals too (AI-1)', function (): void {
    $draft = $this->draft();

    expect($this->ask($this->bram, PostEntry::class, ['entry' => $draft->id, 'seen' => strtoupper($draft->fingerprint)])->number)->toBe('2026-MEM-00001');
});

it('needs to know what the person saw (AI-1)', function (): void {
    expect($this->refusedWith(PostEntry::class, ['entry' => $this->draft()->id]))->toBe([Refused::INVALID_INPUT, ['seen' => 'required']]);
});

it('has the same fingerprint before and after posting, of what the entry shows (AI-1, API-3)', function (): void {
    $draft = $this->draft();
    $entry = $this->ask($this->bram, PostEntry::class, $this->postInput($draft));

    expect($entry->fingerprint)->toBe($draft->fingerprint)->toMatch('/^[0-9a-f]{64}$/D')
        ->and($this->ask($this->bram, GetEntry::class, ['entry' => $draft->id])->fingerprint)->toBe($draft->fingerprint);
});

it('answers a retry of a posting with the same result, without logging it again (API-3)', function (): void {
    $draft = $this->draft();
    $entry = $this->ask($this->bram, PostEntry::class, $this->postInput($draft));
    $logged = $this->logged()->count();

    expect($this->ask($this->bram, PostEntry::class, ['entry' => strtoupper($draft->id), 'seen' => $draft->fingerprint]))->toEqual($entry)
        ->and($this->logged()->count())->toBe($logged)
        ->and((int) DB::table('journal_sequences')->value('last_number'))->toBe(1);
});

it('refuses a posting of the same entry by somebody else as final, and logs it (AUD-1, API-3)', function (): void {
    $draft = $this->draft();
    $this->ask($this->bram, PostEntry::class, $this->postInput($draft));

    expect($this->refusal(fn () => $this->ask($this->anna, PostEntry::class, $this->postInput($draft)))->refusal)->toBe(LedgerRefusal::ENTRY_IS_FINAL)
        ->and([$this->logged()->last()->action, $this->logged()->last()->result])->toBe(['entries.post', 'refused']);
});

it('numbers per journal and fiscal year, from 1 and without gaps, in the order of posting (LED-7)', function (): void {
    $this->year('2027-01-01', '2027-12-31');
    $late = $this->draft(['entryDate' => '2026-01-01']);
    $numbers = [$this->posted(['entryDate' => '2026-12-31'])->number, $this->posted(['journal' => $this->journalId('INK')])->number, $this->posted(['entryDate' => '2027-01-01'])->number];
    $unbalanced = $this->draft(['lines' => [$this->euro('4500', 1), $this->euro('1600', -2)]]);

    expect($this->refusedWith(PostEntry::class, $this->postInput($unbalanced))[0])->toBe(LedgerRefusal::ENTRY_NOT_BALANCED)
        ->and([...$numbers, $this->ask($this->bram, PostEntry::class, $this->postInput($late))->number])->toBe(['2026-MEM-00001', '2026-INK-00001', '2027-MEM-00001', '2026-MEM-00002']);
});

it('tells the numbers of short and long years with the same label apart (LED-7)', function (): void {
    foreach ([['2027-01-01', '2027-03-31'], ['2027-04-01', '2027-06-30'], ['2027-07-01', '2027-07-31'], ['2027-08-01', '2028-12-31']] as [$start, $end]) {
        $this->year($start, $end);
    }
    $this->journal(['code' => '2027-MEM']);

    expect(array_map(fn (string $date): ?string => $this->posted(['entryDate' => $date])->number, ['2027-01-01', '2027-04-01', '2027-07-01', '2027-08-01']))
        ->toBe(['2027-MEM-00001', '2027.2-MEM-00001', '2027.3-MEM-00001', '2027/2028-MEM-00001']);
});

it('stores a booking exactly the same on every database (LED-1, LED-3, DB-1)', function (string $journal, array $lines): void {
    $input = array_map(fn (array $line): array => count($line) === 2 ? $this->euro(...$line) : $this->foreign(...$line), $lines);
    $entry = $this->posted(['journal' => $this->journalId($journal), 'lines' => $input]);

    expect(array_map(fn (object $line): array => [$line->accountCode, $line->amount, $line->currency, $line->baseAmount], $entry->lines))
        ->toBe(array_map(fn (array $line): array => [$line[0], $line[1], $line[4] ?? (count($line) === 2 ? 'EUR' : 'USD'), $line[2] ?? $line[1]], $lines))
        ->and($entry->status)->toBe(EntryStatus::Final);
})->with([
    '2. purchase' => ['INK', [['4500', 8450], ['1520', 1775], ['1600', -10225]]],
    '3. sale' => ['VRK', [['1300', 121000], ['8000', -100000], ['1500', -21000]]],
    '4. sale with two VAT rates' => ['VRK', [['1300', 56678], ['8000', -33333], ['8010', -14995], ['1500', -7000], ['1510', -1350]]],
    '8. purchase in March' => ['INK', [['4500', 25000], ['1520', 5250], ['1600', -30250]]],
    '10. export in dollars' => ['VRK', [['1300', 100000, 93458, '1.0700'], ['8030', -100000, -93458, '1.0700']]],
    '12. rounding over three lines' => ['INK', [['4500', 3333, 3114, '1.0704'], ['4400', 3333, 3114, '1.0704'], ['4900', 3334, 3114, '1.0704'], ['1600', -10000, -9342, '1.0704']]],
    // B8: the total and the VAT are rounded on their own, the rest goes by largest remainder, so 934.579... becomes 934.57.
    'B8, mixed signs' => ['VRK', [['1300', 12100, 11308], ['8030', -100000, -93457], ['8030', 90000, 84112], ['1500', -2100, -1963]]],
    'one line takes the rest' => ['INK', [
        ['4500', 988, 100, '10'], ['4400', 992, 99, '10'], ['1600', -664, -67, '10'], ['1600', -664, -66, '10'], ['1600', -652, -66, '10'],
    ]],
    '13. buying dollars' => ['BNK', [
        ['1100', -187850], ['4920', 500], ['1190', 187350], ['1110', 200000, 187350, '1.067520683213'], ['1190', -200000, -187350, '1.067520683213'],
    ]],
    '15. purchase in yen' => ['INK', [['7000', 150000, 86770, '172.87', 'JPY'], ['1600', -150000, -86770, '172.87', 'JPY']]],
    '16. export in dinars' => ['VRK', [
        ['1300', 125500, 38215, '3.0450', 'KWD', ['rateBasis' => 'base_per_foreign']], ['8030', -125500, -38215, '3.0450', 'KWD', ['rateBasis' => 'base_per_foreign']],
    ]],
    'the largest amount' => ['MEM', [['4500', PHP_INT_MAX], ['4400', PHP_INT_MAX], ['1600', -PHP_INT_MAX], ['1700', -PHP_INT_MAX]]],
    'the largest foreign amount' => ['MEM', [['4500', PHP_INT_MAX, PHP_INT_MAX, '1'], ['1600', -PHP_INT_MAX, -PHP_INT_MAX, '1']]],
]);

it('takes lines with only a base amount (LED-1)', function (): void {
    $base = fn (string $account, int $amount, string $kind, array $values = []): array => [
        'account' => $this->accountId($account), 'amount' => 0, 'baseAmount' => $amount, 'currency' => 'USD', 'kind' => $kind, ...$values,
    ];
    $receipt = $this->posted(['lines' => [$this->foreign('1110', 100000, 92507, '1.0810'), $base('9110', 951, 'exchange_difference'), $this->foreign('1300', -100000, -93458)]]);
    $rate = ['rate' => '1.0555', 'rateBasis' => 'foreign_per_base', 'rateDate' => '2026-12-31', 'rateSource' => 'ecb'];
    $revaluation = $this->posted(['entryDate' => '2026-12-31', 'lines' => [$base('1690', 1154, 'revaluation', $rate), $base('9100', -1154, 'revaluation', $rate)]]);

    expect([$receipt->lines[1]->amount, $receipt->lines[1]->baseAmount, $receipt->lines[1]->rate])->toBe([0, 951, null])
        ->and($revaluation->lines[0]->rate)->toBe('1.0555');
});

it('gives a rate back exactly, on every database (LED-4)', function (string $rate, string $stored, int $base): void {
    $line = fn (string $account, int $sign): array => $this->foreign($account, $sign * 100, $sign * $base, $rate, values: ['rateBasis' => 'base_per_foreign']);
    $entry = $this->posted(['lines' => [$line('4500', 1), $line('1600', -1)]]);

    expect([$entry->lines[0]->rate, $entry->lines[0]->rateBasis->value, $entry->lines[0]->rateDate, $entry->lines[0]->rateSource])->toBe([$stored, 'base_per_foreign', '2026-01-15', 'ecb']);
})->with([
    ['0.123456789012', '0.123456789012', 12], ['1.0700', '1.07', 107], ['100', '100', 10000], ['123456789012.123456789012', '123456789012.123456789012', 12345678901212], ['0.000000000001', '0.000000000001', 0],
    ['01.07', '1.07', 107], ['0001.5', '1.5', 150], ['00.5', '0.5', 50], ['000.000000000001', '0.000000000001', 0], ['1.000', '1', 100],
]);

it('lets only a bookkeeper and an owner post (API-2)', function (): void {
    $draft = $this->draft();

    foreach ([$this->cas, $this->dina] as $person) {
        expect($this->refusal(fn () => $this->ask($person, PostEntry::class, $this->postInput($draft)))->refusal)->toBe(Refused::FORBIDDEN);
    }
});
