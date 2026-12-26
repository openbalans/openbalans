<?php

declare(strict_types=1);

use Openbalans\Core\Administrations\NoCurrentAdministration;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Entries\DeleteDraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\GetEntry;
use Openbalans\Core\Ledger\Actions\Entries\ListEntries;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\Entries\UpdateDraftEntry;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Ledger\Models\JournalLine;
use Openbalans\Core\Ledger\Models\JournalSequence;
use Tests\Support\Ledger\KeepsEntries;

pest()->use(KeepsEntries::class);

// Bram is bookkeeper in both, and both have the same chart, journals and year: only the administration keeps them apart.
beforeEach(function (): void {
    $this->setUpEntries();
    $this->setUpLedgerOf($this->b);
    $this->posted(administration: $this->b->id);
    $this->draftOfB = $this->draft(administration: $this->b->id);
    $this->draftOfA = $this->draft();
    $this->before = $this->entriesOf($this->b->id);
});

it('answers the same for a record of another administration and one that does not exist (DATA-1)', function (string $action, Closure $input, array $fields): void {
    $answer = fn (string $entry, string $journal, string $account): array => $this->refusedWith($action, $input->call($this, $entry, $journal, $account));
    $nobody = '00000000-0000-7000-8000-000000000000';

    expect($answer($this->draftOfB->id, $this->journalId('MEM', $this->b->id), $this->accountId('4500', $this->b->id)))
        ->toBe($answer($nobody, $nobody, $nobody))->toBe([Refused::NOT_FOUND, $fields])
        ->and($this->entriesOf($this->b->id))->toBe($this->before);
})->with([
    'view' => [GetEntry::class, fn (string $entry): array => ['entry' => $entry], []],
    'post' => [PostEntry::class, fn (string $entry): array => ['entry' => $entry, 'seen' => str_repeat('0', 64)], []],
    'delete' => [DeleteDraftEntry::class, fn (string $entry): array => ['entry' => $entry], []],
    'update' => [UpdateDraftEntry::class, fn (string $entry): array => ['entry' => $entry, ...$this->entryInput()], []],
    'draft in the journal' => [DraftEntry::class, fn (string $entry, string $journal): array => $this->entryInput(['journal' => $journal]), []],
    'draft on the account' => [DraftEntry::class, fn (string $entry, string $journal, string $account): array => $this->entryInput(['lines' => [$this->euro('1600', 5), [...$this->euro('4500', -5), 'account' => $account]]]), ['lines.1.account' => 'not_found']],
    'move to the journal' => [UpdateDraftEntry::class, fn (string $entry, string $journal): array => ['entry' => $this->draftOfA->id, ...$this->entryInput(['journal' => $journal])], []],
    'move to the account' => [UpdateDraftEntry::class, fn (string $entry, string $journal, string $account): array => ['entry' => $this->draftOfA->id, ...$this->entryInput(['lines' => [[...$this->euro('4500', -5), 'account' => $account]]])], ['lines.0.account' => 'not_found']],
    'list of the journal' => [ListEntries::class, fn (string $entry, string $journal): array => ['journal' => $journal], []],
    'list after the entry' => [ListEntries::class, fn (string $entry): array => ['after' => $entry], []],
]);

it('lists its own entries and starts its own numbers (DATA-1, LED-7)', function (): void {
    expect(array_column($this->ask($this->bram, ListEntries::class)->entries, 'id'))->toBe([$this->draftOfA->id])
        ->and($this->ask($this->bram, PostEntry::class, $this->postInput($this->draftOfA))->number)->toBe('2026-MEM-00001')
        ->and($this->entriesOf($this->b->id))->toBe($this->before);
});

it('reads its own rows only, and none without an administration (DATA-1)', function (string $model, int $ofA): void {
    expect($this->in($this->a, fn (): int => $model::query()->count()))->toBe($ofA)
        ->and($this->in($this->b, fn (): int => $model::query()->count()))->toBeGreaterThan(0)
        ->and(fn (): int => $model::query()->count())->toThrow(NoCurrentAdministration::class);
})->with([[JournalEntry::class, 1], [JournalLine::class, 3], [JournalSequence::class, 0]]);
