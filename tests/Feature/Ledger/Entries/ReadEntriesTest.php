<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\EntryList;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\Entries\EntrySummary;
use Openbalans\Core\Ledger\Actions\Entries\GetEntry;
use Openbalans\Core\Ledger\Actions\Entries\ListEntries;
use Openbalans\Core\Runner\Permissions;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Ledger\KeepsEntries;

pest()->use(KeepsEntries::class);

beforeEach(function (): void {
    $this->setUpEntries();
    $this->list = fn (array $input = []): EntryList => $this->ask($this->dina, ListEntries::class, $input);
    $this->names = fn (array $input = []): array => array_column(($this->list)($input)->entries, 'description');
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $entry = $this->draft();
    app(CurrentAdministration::class)->set($this->a->id);

    SameEverywhere::prove(GetEntry::class, ['entry' => $entry->id], $entry);
    SameEverywhere::prove(ListEntries::class, [], new EntryList([
        new EntrySummary($entry->id, EntryStatus::Draft, null, $entry->journal, '2026-01-15', 'Kantoorkosten', null, '10225', 'EUR', 2, true),
    ], null, 'EUR', 2));
});

it('shows one entry to everyone who may read, and logs that (AUD-4)', function (): void {
    $entry = $this->posted();

    expect($this->ask($this->dina, GetEntry::class, ['entry' => strtoupper($entry->id)]))->toEqual($entry)
        ->and($this->lastLogged())->toBe(['entries.view', 'journal_entry', $entry->id, null]);
});

it('lists the newest first and filters', function (): void {
    $this->posted(['description' => 'Maart', 'entryDate' => '2026-03-01']);
    $this->draft(['description' => 'Januari']);
    $this->draft(['description' => 'Inkoop', 'entryDate' => '2026-02-28', 'journal' => $this->journalId('INK')]);

    expect(($this->names)())->toBe(['Maart', 'Inkoop', 'Januari'])
        ->and($this->lastLogged())->toBe(['entries.list', 'administration', (string) $this->a->id, null])
        ->and(($this->names)(['status' => 'draft']))->toBe(['Inkoop', 'Januari'])
        ->and(($this->names)(['status' => 'final']))->toBe(['Maart'])
        ->and(($this->names)(['journal' => strtoupper($this->journalId('INK'))]))->toBe(['Inkoop'])
        ->and(($this->names)(['fromDate' => '2026-02-28']))->toBe(['Maart', 'Inkoop'])
        ->and(($this->names)(['untilDate' => '2026-02-28']))->toBe(['Inkoop', 'Januari'])
        ->and(($this->list)(['status' => 'final'])->entries[0]->number)->toBe('2026-MEM-00001');
});

it('tells what an agent proposed, and lists those apart (AI-1, UX-4)', function (): void {
    $this->grant(Permission::Propose);
    $ai = new Requester(RequesterKind::Ai, 'assistant', new Requester(RequesterKind::User, (string) $this->bram->id));
    $this->act(DraftEntry::class, $this->entryInput(['description' => 'Voorstel']), entryPoint: EntryPoint::Mcp, requester: $ai);
    app()->forgetInstance(Permissions::class);
    $this->posted(['description' => 'Definitief']);
    $this->draft(['description' => 'Concept']);

    expect(array_column(($this->list)()->entries, 'proposedBy', 'description'))->toBe(['Concept' => null, 'Definitief' => null, 'Voorstel' => 'ai:assistant'])
        ->and(($this->names)(['status' => 'draft', 'proposed' => true]))->toBe(['Voorstel'])
        ->and(($this->names)(['status' => 'draft', 'proposed' => false]))->toBe(['Concept'])
        ->and(($this->names)(['proposed' => false]))->toBe(['Concept', 'Definitief']);
});

it('totals the debit side in euro, exactly, also beyond an integer and out of balance (LED-3)', function (): void {
    $this->draft(['description' => 'Groot', 'lines' => [$this->euro('4500', PHP_INT_MAX), $this->euro('4500', PHP_INT_MAX), $this->euro('1600', -PHP_INT_MAX)]]);
    $this->draft(['description' => 'Leeg', 'lines' => []]);
    $this->draft(['description' => 'Klein', 'lines' => [$this->euro('4500', 1), $this->euro('1600', -9)]]);

    expect(array_column(($this->list)()->entries, 'debitTotal', 'description'))->toBe(['Klein' => '1', 'Leeg' => '0', 'Groot' => '18446744073709551614'])
        ->and(array_unique(array_map(fn (EntrySummary $entry): string => "{$entry->baseCurrency} {$entry->baseExponent}", ($this->list)()->entries)))->toBe(['EUR 2'])
        ->and([($this->list)()->baseCurrency, ($this->list)()->baseExponent])->toBe(['EUR', 2]);
});

it('totals the debit side in euro over every currency, so an exchange through 1190 counts both of its legs (LED-1)', function (): void {
    $this->posted(['description' => 'Licentie', 'lines' => [$this->foreign('4500', 1070, 1000), $this->foreign('1600', -1070, -1000)]]);
    $this->posted(['description' => 'Wissel', 'lines' => [
        $this->foreign('1110', 1070, 1000), $this->foreign('1190', -1070, -1000), $this->euro('1190', 1000), $this->euro('1000', -1000),
    ]]);

    expect(array_column(($this->list)()->entries, 'debitTotal', 'description'))->toBe(['Wissel' => '2000', 'Licentie' => '1000']);
});

it('tells which entries posting would take as balanced (LED-1)', function (): void {
    $this->posted(['description' => 'Definitief']);
    $this->draft(['description' => 'Klopt']);
    $this->draft(['description' => 'Verschil', 'lines' => [$this->euro('4500', 1), $this->euro('1600', -9)]]);
    $this->draft(['description' => 'Een regel', 'lines' => [$this->euro('4500', 100)]]);
    $this->draft(['description' => 'Wissel', 'lines' => [$this->euro('1190', 100), $this->euro('1000', -100)]]);
    $this->draft(['description' => 'Valuta', 'lines' => [$this->foreign('4500', 1070, 1000), $this->foreign('1600', -1069, -999)]]);

    expect(array_column(($this->list)()->entries, 'balanced', 'description'))->toBe([
        'Valuta' => false, 'Wissel' => false, 'Een regel' => false, 'Verschil' => false, 'Klopt' => true, 'Definitief' => true,
    ]);
});

it('has an index for the list in every filter, in its order (DB-3)', function (): void {
    expect(array_column(Schema::getIndexes('journal_entries'), 'columns'))->toContain(
        ['administration_id', 'entry_date', 'id'], ['administration_id', 'journal_id', 'entry_date', 'id'], ['administration_id', 'status', 'entry_date', 'id'],
    );
});

it('goes through the pages without losing or repeating an entry', function (): void {
    foreach (range(1, 52) as $number) {
        // Many on one day, so the date alone does not decide.
        $this->draft(['description' => "Boeking {$number}", 'entryDate' => $number <= 2 ? '2026-01-01' : '2026-01-15', 'lines' => []]);
    }
    $first = ($this->list)();
    $this->draft(['description' => 'Later toegevoegd', 'entryDate' => '2026-12-31', 'lines' => []]);
    $second = ($this->list)(['after' => strtoupper((string) $first->next)]);
    $names = array_column([...$first->entries, ...$second->entries], 'description');

    expect([count($first->entries), count($second->entries), $second->next])->toBe([50, 2, null])
        ->and($names)->toBe(array_map(fn (int $number): string => "Boeking {$number}", range(52, 1)));
});

it('has no next page when the last one is exactly full', function (): void {
    foreach (range(1, 50) as $number) {
        $this->draft(['lines' => []]);
    }

    expect(($this->list)()->next)->toBeNull();
});

it('refuses filters that do not exist', function (array $input, array $answer): void {
    expect($this->refusedWith(ListEntries::class, $input))->toBe($answer);
})->with([
    'from' => [['fromDate' => '2026-02-30'], [Refused::INVALID_INPUT, ['fromDate' => 'invalid']]],
    'until' => [['untilDate' => 'now'], [Refused::INVALID_INPUT, ['untilDate' => 'invalid']]],
    'journal' => [['journal' => 'x'], [Refused::NOT_FOUND, []]],
    'after' => [['after' => 'x'], [Refused::NOT_FOUND, []]],
]);
