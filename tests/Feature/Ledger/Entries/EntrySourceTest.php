<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Entries\DeleteDraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\Entries\SourceOutput;
use Openbalans\Core\Ledger\Actions\Entries\UpdateDraftEntry;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Tests\Support\Ledger\KeepsEntries;

pest()->use(KeepsEntries::class);

beforeEach(function (): void {
    $this->setUpEntries();
    $this->source = ['sourceType' => 'bank.import', 'sourceId' => 'NL-2026/01#7'];
});

it('gives the existing entry when a source is offered again, whatever happened to it (LED-9, QUE-1)', function (): void {
    $draft = $this->draft($this->source);
    $before = $this->entriesOf($this->a->id);

    expect($this->draft($this->source))->toEqual($draft)
        ->and($this->entriesOf($this->a->id))->toBe($before)
        ->and($this->lastLogged())->toBe(['entries.draft', 'journal_entry', $draft->id, null]);

    $changed = $this->ask($this->bram, UpdateDraftEntry::class, ['entry' => $draft->id, ...$this->entryInput(['description' => 'Verbeterd'])]);
    expect($this->draft($this->source)->description)->toBe('Verbeterd');

    $this->ask($this->bram, PostEntry::class, $this->postInput($changed));
    expect([$this->draft($this->source)->status, $this->draft($this->source)->number])->toBe([EntryStatus::Final, '2026-MEM-00001'])
        ->and(DB::table('journal_entries')->count())->toBe(1);
});

it('refuses other content for the same source (LED-9)', function (array $values): void {
    $this->draft($this->source);

    expect($this->refusedWith(DraftEntry::class, $this->entryInput([...$this->source, ...$values])))->toBe([LedgerRefusal::SOURCE_CONTENT_DIFFERS, ['sourceId' => LedgerRefusal::SOURCE_CONTENT_DIFFERS]])
        ->and(DB::table('journal_entries')->count())->toBe(1);
})->with([
    'description' => [['description' => 'Anders']],
    'lines' => [['lines' => []]],
    'posting rule' => [['ruleCode' => 'fee', 'ruleVersion' => '1']],
]);

it('reads the same content in another notation as the same (LED-9, DB-1)', function (string $first, string $second): void {
    $line = fn (string $rate): array => ['lines' => [$this->foreign('4500', 10000, 9346, $rate)]];
    $draft = $this->draft([...$this->source, ...$line($first)]);
    $again = $this->entryInput([...$this->source, ...$line($second), 'journal' => strtoupper($this->journalId('MEM'))]);
    $again['lines'][0]['account'] = strtoupper($again['lines'][0]['account']);

    expect($this->ask($this->bram, DraftEntry::class, $again)->id)->toBe($draft->id)
        ->and($draft->lines[0]->rate)->toBe('1.07');
})->with([['1.0700', '1.07'], ['01.07', '1.07'], ['1.07', '001.070']]);

it('takes another version, part, type or spelling as another source (LED-9, DB-1)', function (array $values): void {
    $first = $this->draft($this->source);

    expect($this->draft([...$this->source, ...$values])->id)->not->toBe($first->id);
})->with([[['sourceVersion' => '2']], [['sourcePart' => '2']], [['sourceType' => 'bank']], [['sourceId' => 'nl-2026/01#7']]]);

it('keeps the sources of administrations apart (DATA-1)', function (): void {
    $this->setUpLedgerOf($this->b);
    $ofB = $this->draft($this->source, $this->b->id);

    expect($this->draft([...$this->source, 'description' => 'Anders'])->id)->not->toBe($ofB->id)
        ->and($this->draft($this->source, $this->b->id)->id)->toBe($ofB->id);
});

it('makes a manual entry its own source, so two equal ones are two entries', function (): void {
    [$one, $two] = [$this->draft(), $this->draft()];

    expect([$one->source, $two->source])->toEqual([new SourceOutput('manual', $one->id, '1', '1', null, null), new SourceOutput('manual', $two->id, '1', '1', null, null)])
        ->and($one->id)->not->toBe($two->id);
});

it('takes a source again after its draft was deleted', function (): void {
    $draft = $this->draft($this->source);
    $this->ask($this->bram, DeleteDraftEntry::class, ['entry' => $draft->id]);

    expect($this->draft($this->source)->id)->not->toBe($draft->id);
});

it('takes a whole source and a whole posting rule only (AUD-2)', function (array $values, array $fields): void {
    expect($this->refusedWith(DraftEntry::class, $this->entryInput($values)))->toBe([Refused::INVALID_INPUT, $fields]);
})->with([
    'type without an id' => [['sourceType' => 'bank'], ['sourceId' => 'required']],
    'id without a type' => [['sourceId' => '1'], ['sourceType' => 'required']],
    'version without a source' => [['sourceVersion' => '1'], ['sourceType' => 'required', 'sourceId' => 'required']],
    'part without a source' => [['sourcePart' => '1'], ['sourceType' => 'required', 'sourceId' => 'required']],
    'says it is manual' => [['sourceType' => 'manual', 'sourceId' => '1'], ['sourceType' => 'invalid']],
    'type in capitals' => [['sourceType' => 'Bank', 'sourceId' => '1'], ['sourceType' => 'invalid']],
    'space in the id' => [['sourceType' => 'bank', 'sourceId' => 'a b'], ['sourceId' => 'invalid']],
    'accent in the version' => [['sourceType' => 'bank', 'sourceId' => '1', 'sourceVersion' => "\u{E9}"], ['sourceVersion' => 'invalid']],
    'space in the part' => [['sourceType' => 'bank', 'sourceId' => '1', 'sourcePart' => 'a b'], ['sourcePart' => 'invalid']],
    'rule without a version' => [['ruleCode' => 'fee'], ['ruleVersion' => 'required']],
    'version without a rule' => [['ruleVersion' => '1'], ['ruleCode' => 'required']],
    'space in a rule' => [['ruleCode' => 'a b', 'ruleVersion' => 'c d'], ['ruleCode' => 'invalid', 'ruleVersion' => 'invalid']],
]);
