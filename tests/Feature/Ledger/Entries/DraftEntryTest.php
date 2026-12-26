<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Entries\DeleteDraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\EntryOutput;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\Entries\LineKind;
use Openbalans\Core\Ledger\Actions\Entries\LineOutput;
use Openbalans\Core\Ledger\Actions\Entries\OriginOutput;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\Entries\SourceOutput;
use Openbalans\Core\Ledger\Actions\Entries\UpdateDraftEntry;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\Entries\EntryChanges;
use Openbalans\Core\Ledger\Entries\EntryOrigin;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Trace;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Ledger\KeepsEntries;

pest()->use(KeepsEntries::class);

beforeEach(fn () => $this->setUpEntries());

it('behaves the same through every entry point (ARC-2)', function (): void {
    $draft = $this->draft();
    $values = get_object_vars($draft);
    $source = ['sourceType' => 'bank.import', 'sourceId' => 'A-1', 'sourceVersion' => '2', 'sourcePart' => 'fee', 'ruleCode' => 'bank_fee', 'ruleVersion' => '3'];
    app(CurrentAdministration::class)->set($this->a->id);

    // Who asked, and how, differs per entry point.
    SameEverywhere::prove(
        DraftEntry::class, $this->entryInput($source),
        new EntryOutput(...[...$values, 'source' => new SourceOutput(...array_values($source))]), generated: ['id', 'origin', 'fingerprint'],
    );
    // An AI asks everywhere, because through MCP only AI can, and it becomes the proposer (AI-2). A person keeps the origin, as the next test shows.
    $ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, '1'));
    SameEverywhere::prove(
        UpdateDraftEntry::class, ['entry' => $draft->id, ...$this->entryInput(['description' => 'Papier'])],
        new EntryOutput(...[...$values, 'description' => 'Papier', 'origin' => new OriginOutput($draft->origin->createdBy, 'ai:assistant', 'user:1', 'screen')]),
        generated: ['fingerprint'], requester: $ai,
    );
    SameEverywhere::prove(DeleteDraftEntry::class, ['entry' => $draft->id], $draft);
    SameEverywhere::prove(DraftEntry::class, $this->entryInput(['entryDate' => '2027-01-01']), new Refused(LedgerRefusal::NO_FISCAL_YEAR, ['entryDate' => LedgerRefusal::NO_FISCAL_YEAR]));
});

it('gives the fingerprint of the stored entry, and keeps the origin when a person changes it (AI-1, AUD-1)', function (): void {
    $draft = $this->draft();
    $stored = fn (): string => $this->in($this->a, fn (): string => EntryChanges::fingerprint(JournalEntry::query()->with(JournalEntry::DETAILS)->where('uuid', $draft->id)->firstOrFail()));
    expect($draft->fingerprint)->toBe($stored());

    $changed = $this->ask($this->bram, UpdateDraftEntry::class, ['entry' => $draft->id, ...$this->entryInput(['description' => 'Papier'])]);
    expect($changed->fingerprint)->toBe($stored())->not->toBe($draft->fingerprint)
        ->and($changed->origin)->toEqual($draft->origin);
});

it('makes a draft without a number, and logs it (AUD-1)', function (): void {
    $draft = $this->draft(['documentDate' => '2026-01-12']);

    expect($draft->status)->toBe(EntryStatus::Draft)
        ->and([$draft->number, $draft->postedAt, $draft->approvedBy])->toBe([null, null, null])
        ->and([$draft->entryDate, $draft->documentDate, $draft->description])->toBe(['2026-01-15', '2026-01-12', 'Kantoorkosten'])
        ->and($draft->origin)->toEqual(new OriginOutput("user:{$this->bram->id}", null, null, 'screen'))
        ->and($draft->source)->toEqual(new SourceOutput('manual', $draft->id, '1', '1', null, null))
        ->and($draft->lines[0])->toEqual(new LineOutput(1, $this->accountId('4500'), '4500', LineKind::Ordinary, 8450, 'EUR', 2, 8450, null, null, null, null, null))
        ->and($this->lastLogged())->toBe(['entries.draft', 'journal_entry', $draft->id, [
            'journal' => ['old' => null, 'new' => 'MEM'], 'entry_date' => ['old' => null, 'new' => '2026-01-15'], 'document_date' => ['old' => null, 'new' => '2026-01-12'],
            'description' => ['old' => null, 'new' => 'Kantoorkosten'], 'source_type' => ['old' => null, 'new' => 'manual'],
            'source_id' => ['old' => null, 'new' => $draft->id], 'source_version' => ['old' => null, 'new' => '1 1'],
            'line_1' => ['old' => null, 'new' => '4500 ordinary EUR 8450 / 8450'], 'line_2' => ['old' => null, 'new' => '1520 ordinary EUR 1775 / 1775'],
            'line_3' => ['old' => null, 'new' => '1600 ordinary EUR -10225 / -10225'],
        ]]);
});

it('logs the id of a source whole, also when the type before it ends in two letters (AUD-1, SEC-12)', function (): void {
    // Read together with the "al" of its type, this id passes for an Albanian bank account number.
    $this->draft(['sourceType' => 'bank.journal', 'sourceId' => '0195cd05-c9ed-4596-b2e4-edfff05e45f2']);

    expect($this->lastLogged()[3]['source_id'])->toBe(['old' => null, 'new' => '0195cd05-c9ed-4596-b2e4-edfff05e45f2']);
});

it('logs the rule that made the draft (AUD-1)', function (): void {
    $this->draft(['ruleCode' => 'bank_fee', 'ruleVersion' => '3']);

    expect($this->lastLogged()[3]['rule'])->toBe(['old' => null, 'new' => 'bank_fee 3']);
});

it('finds an account by its id in capitals too', function (): void {
    $draft = $this->draft(['lines' => [[...$this->euro('4500', 5), 'account' => strtoupper($this->accountId('4500'))]]]);

    expect($draft->lines[0]->account)->toBe($this->accountId('4500'));
});

it('has the same fingerprint whatever the order in which the lines were read (AI-1)', function (): void {
    $draft = $this->draft();
    $entry = $this->in($this->a, fn (): JournalEntry => JournalEntry::query()->with(JournalEntry::DETAILS)->where('uuid', $draft->id)->firstOrFail());

    expect(EntryChanges::fingerprint($entry->setRelation('lines', $entry->lines->reverse()->values())))->toBe($draft->fingerprint);
});

it('takes a draft that is out of balance or has no lines yet', function (array $amounts): void {
    $draft = $this->draft(['lines' => array_map(fn (int $amount): array => $this->euro('4500', $amount), $amounts)]);

    expect(array_column($draft->lines, 'amount'))->toBe($amounts);
})->with([[[]], [[100]], [[100, -99]]]);

it('changes a draft and logs only what changed, with the old value (AUD-1)', function (): void {
    $draft = $this->draft();
    $changed = $this->ask($this->cas, UpdateDraftEntry::class, ['entry' => strtoupper($draft->id), ...$this->entryInput([
        'journal' => $this->journalId('INK'), 'entryDate' => '2026-02-01',
        'lines' => [$this->euro('4500', 8450), [...$this->foreign('1600', -100, -93), 'description' => 'Factuur 7']],
    ])]);

    expect([$changed->id, $changed->journal, $changed->entryDate, count($changed->lines)])->toBe([$draft->id, $this->journalId('INK'), '2026-02-01', 2])
        // Who made it stays; the log tells who changed it.
        ->and($changed->origin->createdBy)->toBe("user:{$this->bram->id}")
        ->and($this->lastLogged())->toBe(['entries.update_draft', 'journal_entry', $draft->id, [
            'journal' => ['old' => 'MEM', 'new' => 'INK'], 'entry_date' => ['old' => '2026-01-15', 'new' => '2026-02-01'],
            'line_2' => ['old' => '1520 ordinary EUR 1775 / 1775', 'new' => '1600 ordinary USD -100 / -93, 1.07 foreign_per_base 2026-01-15 ecb, Factuur 7'],
            'line_3' => ['old' => '1600 ordinary EUR -10225 / -10225', 'new' => null],
        ]])
        ->and(DB::table('journal_entries')->value('period_id'))->toEqual(DB::table('periods')->where('administration_id', $this->a->id)->where('number', 2)->value('id'));
});

it('deletes a draft with its lines and logs what it held (AUD-1)', function (): void {
    $draft = $this->draft(['lines' => [$this->euro('4500', 5)]]);

    expect($this->ask($this->cas, DeleteDraftEntry::class, ['entry' => $draft->id]))->toEqual($draft)
        ->and(DB::table('journal_entries')->count() + DB::table('journal_lines')->count())->toBe(0)
        ->and($this->lastLogged())->toBe(['entries.delete_draft', 'journal_entry', $draft->id, [
            'journal' => ['old' => 'MEM', 'new' => null], 'entry_date' => ['old' => '2026-01-15', 'new' => null], 'description' => ['old' => 'Kantoorkosten', 'new' => null],
            'source_type' => ['old' => 'manual', 'new' => null],
            'source_id' => ['old' => $draft->id, 'new' => null], 'source_version' => ['old' => '1 1', 'new' => null], 'line_1' => ['old' => '4500 ordinary EUR 5 / 5', 'new' => null],
        ]]);
});

it('does not change or delete a final entry (LED-2)', function (): void {
    $entry = $this->posted();
    $before = $this->entriesOf($this->a->id);
    $refused = [LedgerRefusal::ENTRY_IS_FINAL, ['entry' => LedgerRefusal::ENTRY_IS_FINAL]];

    expect($this->refusedWith(UpdateDraftEntry::class, ['entry' => $entry->id, ...$this->entryInput()]))->toBe($refused)
        ->and($this->refusedWith(DeleteDraftEntry::class, ['entry' => $entry->id]))->toBe($refused)
        ->and($this->entriesOf($this->a->id))->toBe($before);
});

it('keeps who proposed, made and asked apart (AUD-1, AI-1)', function (): void {
    $this->grant(Permission::Propose);
    $ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, (string) $this->cas->id));
    $draft = $this->act(DraftEntry::class, $this->entryInput(), entryPoint: EntryPoint::Mcp, requester: $ai);

    expect($draft->origin)->toEqual(new OriginOutput('ai:assistant', 'ai:assistant', "user:{$this->cas->id}", 'mcp'));
});

it('keeps the mark of AI on a draft it changed, also after a person changes and posts it (AI-2, AUD-1)', function (): void {
    $this->grant(Permission::Propose, Permission::Post);
    $draft = $this->draft();
    $ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, (string) $this->cas->id));
    $proposal = $this->act(UpdateDraftEntry::class, ['entry' => $draft->id, ...$this->entryInput(['description' => 'Voorstel'])], entryPoint: EntryPoint::Mcp, requester: $ai);
    expect($this->lastLogged()[3])->toMatchArray([
        'description' => ['old' => 'Kantoorkosten', 'new' => 'Voorstel'], 'proposed_by' => ['old' => null, 'new' => 'ai:assistant'], 'on_behalf_of' => ['old' => null, 'new' => "user:{$this->cas->id}"],
    ]);
    $changed = $this->ask($this->bram, UpdateDraftEntry::class, ['entry' => $draft->id, ...$this->entryInput()]);
    $entry = $this->ask($this->bram, PostEntry::class, $this->postInput($changed));

    expect($proposal->origin)->toEqual(new OriginOutput("user:{$this->bram->id}", 'ai:assistant', "user:{$this->cas->id}", 'screen'))
        ->and([$changed->origin, $entry->origin])->each->toEqual($proposal->origin)
        ->and($entry->approvedBy)->toBe("user:{$this->bram->id}");
});

it('makes no draft without knowing who asks (AUD-1)', function (): void {
    expect(fn (): array => new EntryOrigin(new Trace)->ofDraft())->toThrow(LogicException::class);
});

it('lets a preparer draft, and a viewer not (API-2)', function (): void {
    $draft = $this->ask($this->cas, DraftEntry::class, $this->entryInput());

    foreach ([DraftEntry::class => $this->entryInput(), UpdateDraftEntry::class => ['entry' => $draft->id, ...$this->entryInput()], DeleteDraftEntry::class => ['entry' => $draft->id]] as $action => $input) {
        expect($this->refusal(fn () => $this->ask($this->dina, $action, $input))->refusal)->toBe(Refused::FORBIDDEN);
    }
});
