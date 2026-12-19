<?php

declare(strict_types=1);

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Transaction;
use Tests\Support\Administrations\Note;
use Tests\Support\Administrations\UsesNotes;

// A tries to write a condition that gets around the administration.
pest()->use(UsesNotes::class);

beforeEach(function (): void {
    app(CurrentAdministration::class)->set($this->a->id);
    $this->allowWrites();
});
afterEach(fn () => $this->assertNoteOfBIsUntouched());

dataset('escapes', [
    'not the own administration' => [0, fn (): Builder => new Note()->newModelQuery()->whereNot('notes.administration_id', $this->a->id)->getQuery()],
    'not the own administration, without scopes' => [0, fn (): Builder => Note::query()->withoutGlobalScopes()->whereNot('notes.administration_id', $this->a->id)->getQuery()],
    'not the own administration, scoped' => [0, fn (): Builder => Note::query()->whereNot('notes.administration_id', $this->a->id)->toBase()],
    'or not' => [1, fn (): Builder => new Note()->newModelQuery()->where('views', 0)->orWhereNot('views', 5)->getQuery()],
    'callback with or' => [1, fn (): Builder => Note::query()->beforeQuery(fn (Builder $query) => $query->orWhere('id', '>', 0))->toBase()],
    'callback with or, without scopes' => [1, fn (): Builder => new Note()->newModelQuery()->beforeQuery(fn (Builder $query) => $query->orWhere('id', '>', 0))->getQuery()],
    'callback that removes the conditions' => [1, fn (): Builder => Note::query()->toBase()->beforeQuery(function (Builder $query): void {
        $query->wheres = [];
        $query->bindings['where'] = [];
    })],
    'replaced binding' => [0, function (): Builder {
        $query = new Note()->newModelQuery()->where('views', 0)->getQuery();
        $query->toSql();

        return $query->setBindings([$this->b->id]);
    }],
    'condition added after compiling' => [1, function (): Builder {
        $query = new Note()->newModelQuery()->where('views', 9)->getQuery();
        $query->toSql();

        return $query->orWhere('id', '>', 0);
    }],
]);

it('reads no other administration through a condition', function (int $rows, Closure $query): void {
    $query = fn (): Builder => $query->call($this);

    expect($query()->get()->pluck('administration_id')->map(intval(...))->all())->toBe(array_fill(0, $rows, $this->a->id))
        ->and($query()->count())->toBe($rows)
        ->and($query()->exists())->toBe($rows === 1)
        ->and(Administration::query()->whereExists($query())->count())->toBe($rows * 2)
        ->and(Administration::query()->whereIn('id', $query()->select('administration_id'))->pluck('id')->all())->toBe(array_fill(0, $rows, $this->a->id));
})->with('escapes');

it('writes to no other administration through a condition', function (int $rows, Closure $query): void {
    expect($query->call($this)->update(['body' => 'changed']))->toBe($rows)
        ->and($query->call($this)->increment('views', 0, ['body' => 'again']))->toBe($rows)
        ->and($query->call($this)->delete())->toBe($rows);
})->with('escapes');

it('force deletes no other administration through a condition', function (): void {
    expect(Note::query()->whereNot('notes.administration_id', $this->a->id)->forceDelete())->toBe(0)
        ->and(Note::query()->beforeQuery(fn (Builder $query) => $query->orWhere('id', '>', 0))->forceDelete())->toBe(1);
});

it('compiles the same statement twice', function (): void {
    $query = Note::query()->where('views', 0)->orWhere('views', 1)->toBase();
    $sql = $query->toSql();
    $bindings = $query->getBindings();

    expect($query->toSql())->toBe($sql)
        ->and($query->getBindings())->toBe($bindings)
        ->and(substr_count($sql, '?'))->toBe(count($bindings))
        ->and($query->get())->toHaveCount(1)
        ->and($query->clone()->get())->toHaveCount(1);
});

it('keeps an insert without rows empty', function (): void {
    expect(Note::query()->insert([]))->toBeTrue()
        ->and(Note::query()->insertOrIgnore([]))->toBe(0)
        ->and(Note::query()->toBase()->insertOrIgnoreReturning([])->all())->toBe([])
        ->and(Note::query()->count())->toBe(1);
});

it('inserts a row with only an administration when there are no values', function (): void {
    $query = new Note()->setTable('drafts')->newQuery()->toBase();
    $id = $query->insertGetId([]);

    expect((int) DB::table('drafts')->where('id', $id)->value('administration_id'))->toBe($this->a->id);
});

it('is not changed by what happens to a subquery afterwards', function (): void {
    $inner = new Note()->newModelQuery()->where('body', 'nothing')->getQuery();
    $outer = [
        Note::query()->toBase()->whereExists($inner),
        Administration::query()->whereExists($inner),
    ];
    $inner->orWhereNotNull('id');

    expect($outer[0]->count())->toBe(0)->and($outer[1]->count())->toBe(0);
});

it('reads only administrations through the administration model', function (Closure $read): void {
    expect(fn (): mixed => $read->call($this))->toThrow(LogicException::class, 'administrations');
})->with([
    'from' => fn (): mixed => Administration::from('notes')->get(),
    'from with an alias' => fn (): mixed => Administration::query()->from('notes', 'administrations')->get(),
    'raw from' => fn (): mixed => Administration::query()->from(new Expression('notes'))->get(),
    'subquery' => fn (): mixed => Administration::query()->fromSub('select * from notes', 'administrations')->get(),
    'setTable' => fn (): mixed => new Administration()->setTable('notes')->newQuery()->get(),
]);

it('still limits a model that reads another table or alias', function (): void {
    expect(Note::from('notes', 'other')->pluck('body')->all())->toBe(['from A'])
        ->and(new Note()->setTable('notes as other')->newQuery()->pluck('body')->all())->toBe(['from A'])
        ->and(fn () => Note::query()->fromSub('select * from notes', 'notes')->get())->toThrow(LogicException::class);
});

it('runs a transaction without giving access to the connection', function (): void {
    $arguments = Transaction::run(function (): array {
        Note::query()->create(['body' => 'kept']);

        return func_get_args();
    });

    expect($arguments)->toBe([])->and(Note::query()->where('body', 'kept')->count())->toBe(1);

    expect(fn (): mixed => Transaction::run(function (): never {
        Note::query()->create(['body' => 'undone']);

        throw new RuntimeException('Failed on purpose.');
    }))->toThrow(RuntimeException::class);

    expect(DB::table('notes')->where('body', 'undone')->exists())->toBeFalse();
});
