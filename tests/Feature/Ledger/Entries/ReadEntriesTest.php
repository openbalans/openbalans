<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Entries\EntryList;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\Entries\EntrySummary;
use Openbalans\Core\Ledger\Actions\Entries\GetEntry;
use Openbalans\Core\Ledger\Actions\Entries\ListEntries;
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
        new EntrySummary($entry->id, EntryStatus::Draft, null, $entry->journal, '2026-01-15', 'Kantoorkosten'),
    ], null));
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
