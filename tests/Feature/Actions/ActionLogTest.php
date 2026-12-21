<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Models\LoggedAction;
use Tests\Support\Actions\ActsOnNotes;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\Probe;

pest()->use(ActsOnNotes::class);

beforeEach(function (): void {
    $this->grant(Permission::Propose);
    $this->act(CreateNote::class, ['body' => 'x']);
});

it('never changes or removes a log row (AUD-1)', function (Closure $change, string $message = 'never changed or removed'): void {
    $this->allowWrites();
    $row = $this->in($this->a, fn (): LoggedAction => LoggedAction::query()->sole());

    expect(fn () => $this->in($this->a, fn () => $change($row)))->toThrow(LogicException::class, $message)
        ->and($this->logged()->sole()->action)->toBe('notes.create');
})->with([
    'save' => [fn (LoggedAction $row) => $row->forceFill(['action' => 'x'])->save()],
    'save without events' => [fn (LoggedAction $row) => $row->forceFill(['action' => 'x'])->saveQuietly()],
    'delete' => [fn (LoggedAction $row) => $row->delete()],
    'destroy' => [fn (LoggedAction $row) => LoggedAction::destroy($row->id)],
    'update by query' => [fn () => LoggedAction::query()->update(['action' => 'x'])],
    'update by base query' => [fn () => LoggedAction::query()->toBase()->update(['action' => 'x'])],
    'update or insert' => [fn (LoggedAction $row) => LoggedAction::query()->toBase()->updateOrInsert(['id' => $row->id], ['action' => 'x'])],
    'increment' => [fn () => LoggedAction::query()->increment('administration_id', 0)],
    'delete by query' => [fn () => LoggedAction::query()->delete()],
    'delete by base query' => [fn () => LoggedAction::query()->toBase()->delete()],
    'upsert' => [fn () => LoggedAction::query()->upsert([['action' => 'x']], ['id']), 'upsert()'],
    'truncate' => [fn () => LoggedAction::query()->truncate(), 'truncate()'],
]);

it('shows only the log of the current administration (DATA-1)', function (): void {
    expect($this->in($this->b, fn (): int => LoggedAction::query()->count()))->toBe(0)
        ->and($this->in($this->a, fn (): int => LoggedAction::query()->withoutGlobalScopes()->count()))->toBe(1)
        ->and($this->in($this->b, fn (): int => LoggedAction::query()->withoutGlobalScopes()->count()))->toBe(0);
});

it('reads long text, large numbers and empty values back as they were (DB-1)', function (): void {
    $changes = ['text' => ['old' => null, 'new' => str_repeat('é😀', 20_000)], 'amount' => ['old' => -5, 'new' => PHP_INT_MAX], 'paid' => ['old' => false, 'new' => true]];
    $this->grant(Permission::Post);
    $this->probe(function (Changes $log) use ($changes): void {
        $log->of('note', 'n-1');
        array_walk($changes, fn (array $change, string $field): Changes => $log->changed($field, $change['old'], $change['new']));
    });
    $this->act(Probe::class, ['id' => 1]);

    $row = $this->in($this->a, fn (): LoggedAction => LoggedAction::query()->where('action', 'notes.probe')->sole());

    expect($row->changes)->toBe($changes)->and($row->occurred_at->utcOffset())->toBe(0);
});

it('keeps the first old value when a field changes twice', function (): void {
    expect(new Changes()->of('note', 1)->changed('body', 'a', 'b')->changed('body', 'b', 'c')->values())
        ->toBe(['body' => ['old' => 'a', 'new' => 'c']]);
});

it('has no room for an outcome, so nobody thinks it was logged', function (): void {
    $this->grant(Permission::Post);
    $this->probe(fn (Changes $changes): Changes => $changes->of('note', 1)->concluded('wrong_password'));

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(LogicException::class, 'no room for an outcome')
        ->and($this->logged()->last()->result)->toBe('failed');
});

it('skips the log only for a repeat that changed nothing (AUD-1, API-3)', function (Closure $changes): void {
    expect(fn (): Changes => $changes(new Changes()->of('note', 1)))->toThrow(LogicException::class, 'repeat');
})->with([
    'repeat after a change' => [fn (Changes $changes): Changes => $changes->changed('body', 'a', 'b')->repeats()],
    'change after a repeat' => [fn (Changes $changes): Changes => $changes->repeats()->changed('body', 'a', 'b')],
]);

it('keeps the row of a repeat that holds changes (AUD-1)', function (): void {
    $this->grant(Permission::Post);
    $this->probe(fn (Changes $changes): Changes => $changes->of('note', 1)->changed('body', 'a', 'b')->concluded('asked', isRepeat: true));

    expect(fn () => $this->act(Probe::class, ['id' => 1]))->toThrow(LogicException::class, 'A repeat with changes')
        ->and($this->logged()->last()->result)->toBe('failed');
});

it('has one subject per action', function (): void {
    new Changes()->of('note', 1)->of('note', 2);
})->throws(LogicException::class);

it('only takes a fixed code as the reason of a refusal, so no data ends up in the log (SEC-12)', function (string $code): void {
    new Refused($code);
})->with(['Not a code', 'iban_NL00', '', str_repeat('a', 51)])->throws(InvalidArgumentException::class);

it('cannot remove an administration with a log', function (): void {
    DB::table('notes')->delete();

    DB::transaction(fn (): int => DB::table('administrations')->delete());
})->throws(QueryException::class);

it('takes a subject that fits, and no text (SEC-12)', function (string $type, string $id): void {
    new Changes()->of($type, $id);
})->with([
    'type with spaces' => ['A note', '1'], 'long type' => [str_repeat('a', 51), '1'],
    'no id' => ['note', ''], 'sentence as id' => ['note', 'jan@example.org'], 'long id' => ['note', str_repeat('a', 101)],
])->throws(InvalidArgumentException::class);
