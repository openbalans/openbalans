<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\NoCurrentAdministration;
use Openbalans\Platform\Administrations\OtherAdministration;
use Openbalans\Platform\Models\Administration;
use Tests\Support\Administrations\Note;
use Tests\Support\Administrations\UsesNotes;

use function Pest\Laravel\get;

// A attacks B: everything below runs as administration A, unless a test says otherwise.
pest()->use(UsesNotes::class);

beforeEach(function (): void {
    app(CurrentAdministration::class)->set($this->a->id);
    $this->allowWrites();
});
afterEach(fn () => $this->assertNoteOfBIsUntouched());

it('stores an administration in euros by default', function (): void {
    expect($this->a->refresh()->base_currency)->toBe('EUR')->and($this->a->name)->toBe('Bakkerij A');
});

it('fills in the administration of a new record', function (Closure $create): void {
    $create->call($this);

    expect(DB::table('notes')->where('body', 'new')->pluck('administration_id')->map(intval(...))->all())->toBe([$this->a->id]);
})->with([
    'create' => fn () => Note::query()->create(['body' => 'new']),
    'saveQuietly' => fn () => new Note(['body' => 'new'])->saveQuietly(),
    'insert' => fn () => Note::query()->insert(['body' => 'new']),
    'insert, several' => fn () => Note::query()->insert([['body' => 'new'], ['body' => 'other']]),
    'insertGetId' => fn () => Note::query()->insertGetId(['body' => 'new']),
    'updateOrCreate' => fn () => Note::query()->updateOrCreate(['body' => 'new'], ['views' => 1]),
    'relation' => fn () => $this->noteOfA->replies()->create(['body' => 'new']),
]);

it('fills in the administration when conflicts are ignored', function (array $unsupported, Closure $create): void {
    if (in_array(DB::getDriverName(), $unsupported, true)) {
        expect(fn (): mixed => $create->call($this))->toThrow(RuntimeException::class, 'does not support');

        return;
    }

    $create->call($this);

    expect(Note::query()->where('body', 'new')->sole()->administration_id)->toBe($this->a->id);
})->with([
    'saveOrIgnore' => [['mysql', 'sqlsrv'], fn () => new Note(['body' => 'new'])->saveOrIgnore()],
    'insertOrIgnore' => [['sqlsrv'], fn () => Note::query()->insertOrIgnore(['body' => 'new'])],
]);

it('reads only its own records', function (Closure $read): void {
    expect(array_values($read->call($this)))->toBe(['from A']);
})->with([
    'all' => fn () => Note::all()->pluck('body')->all(),
    'or condition' => fn () => Note::query()->where('views', 0)->orWhere('views', '>=', 0)->pluck('body')->all(),
    'or condition on the base query' => fn () => Note::query()->toBase()->orWhere('views', 0)->pluck('body')->all(),
    'raw condition' => fn () => Note::query()->whereRaw('views = 0 or views = 0')->pluck('body')->all(),
    'raw column in a condition' => fn () => Note::query()->where(DB::raw('views = 0 or views'), 0)->pluck('body')->all(),
    'scope removed' => fn () => Note::query()->withoutGlobalScope('administration')->pluck('body')->all(),
    'scopes removed' => fn () => Note::query()->withoutGlobalScopes()->orWhere('views', 0)->pluck('body')->all(),
    'query without scopes' => fn () => new Note()->newQueryWithoutScopes()->pluck('body')->all(),
    'model query' => fn () => new Note()->newModelQuery()->pluck('body')->all(),
    'base query' => fn () => Note::query()->getQuery()->pluck('body')->all(),
    'trashed' => fn () => Note::withTrashed()->pluck('body')->all(),
    'cursor' => fn () => Note::query()->cursor()->pluck('body')->all(),
    'chunks' => fn () => Note::query()->lazyById(1)->pluck('body')->all(),
    'union' => fn () => Note::query()->select('body')->union(new Note()->newQueryWithoutScopes()->select('body'))->pluck('body')->all(),
    'pagination' => fn (): array => [...Note::query()->paginate(10)->pluck('body')->all()],
]);

it('finds nothing when asked for another administration', function (): void {
    expect(Note::query()->where('administration_id', $this->b->id)->count())->toBe(0)
        ->and(Note::query()->orWhere('administration_id', $this->b->id)->count())->toBe(0);
});

it('counts only its own records', function (): void {
    $unscoped = new Note()->newQueryWithoutScopes();

    expect(Note::query()->count())->toBe(1)
        ->and($unscoped->count())->toBe(1)
        ->and($unscoped->getQuery()->getCountForPagination())->toBe(1)
        ->and((clone $unscoped)->whereKey($this->noteOfB->id)->exists())->toBeFalse()
        ->and((clone $unscoped)->whereKey($this->noteOfB->id)->getQuery()->exists())->toBeFalse();
});

it('does not find a record of another administration', function (): void {
    expect(Note::query()->find($this->noteOfB->id))->toBeNull()
        ->and($this->noteOfB->fresh())->toBeNull()
        ->and(fn () => $this->noteOfB->refresh())->toThrow(ModelNotFoundException::class)
        ->and(new Note()->newQueryForRestoration($this->noteOfB->id)->first())->toBeNull();
});

it('does not bind a record of another administration to a route', function (): void {
    Route::get('/notes/{note}', fn (Note $note): string => $note->body)->middleware(SubstituteBindings::class);

    get("/notes/{$this->noteOfA->id}")->assertOk()->assertSee('from A');
    get("/notes/{$this->noteOfB->id}")->assertNotFound();
});

it('does not follow a relation to another administration', function (): void {
    // Only a composite foreign key can prevent the reference itself; see ADR-0003.
    $this->noteOfA->update(['parent_id' => $this->noteOfB->id]);

    expect($this->noteOfA->parent()->first())->toBeNull()
        ->and($this->noteOfA->load('parent')->parent)->toBeNull()
        ->and(Note::with('parent')->sole()->parent)->toBeNull()
        ->and(Note::query()->whereHas('parent')->count())->toBe(0)
        ->and(Note::query()->whereHas('parent', fn (Builder $query) => $query->withoutGlobalScopes())->count())->toBe(0)
        ->and(Administration::query()->whereExists(new Note()->newQueryWithoutScopes()->where('body', 'from B')->getQuery())->count())->toBe(0)
        ->and(Note::query()->withCount('parent')->sole()->getAttribute('parent_count'))->toEqual(0)
        ->and($this->noteOfB->replies()->count())->toBe(1);
});

it('keeps the rows of a pivot table in their administration', function (): void {
    $this->in($this->b, fn () => $this->noteOfB->links()->attach($this->noteOfB));
    $other = Note::query()->create(['body' => 'other']);
    $this->noteOfA->links()->attach([$other->id, $this->noteOfB->id]);

    expect($this->noteOfA->links()->pluck('body')->all())->toBe(['other'])
        ->and($this->noteOfB->links()->count())->toBe(0);

    $this->noteOfA->links()->detach($other->id);
    $this->noteOfB->links()->detach($this->noteOfB->id);

    $links = DB::table('note_links')->orderBy('note_id')->get(['administration_id', 'note_id', 'linked_id']);
    expect($links->map(fn (stdClass $link): array => array_map(intval(...), array_values((array) $link)))->all())->toBe([
        [$this->a->id, $this->noteOfA->id, $this->noteOfB->id],
        [$this->b->id, $this->noteOfB->id, $this->noteOfB->id],
    ]);
});

it('changes nothing in bulk outside its own administration', function (int $affected, Closure $change): void {
    // MySQL does not count a row that keeps its values, such as the same updated_at.
    $this->travel(1)->minutes();

    expect($change->call($this))->toBe($affected);
})->with([
    'update' => [1, fn () => Note::query()->update(['body' => 'stolen'])],
    'update without scopes' => [1, fn () => Note::query()->withoutGlobalScopes()->orWhere('views', 0)->update(['body' => 'stolen'])],
    'update on the base query' => [1, fn () => Note::query()->getQuery()->update(['body' => 'stolen'])],
    'increment' => [1, fn () => Note::query()->withoutGlobalScopes()->increment('views')],
    'touch' => [1, fn () => new Note()->newQueryWithoutScopes()->touch()],
    'delete' => [1, fn () => Note::query()->delete()],
    'forceDelete' => [1, fn () => Note::query()->where('views', 0)->orWhere('views', '>=', 0)->forceDelete()],
    'delete by id on the base query' => [0, fn () => Note::query()->getQuery()->delete($this->noteOfB->id)],
    'destroy' => [0, fn () => Note::destroy($this->noteOfB->id)],
]);

it('creates its own record instead of updating that of another administration', function (): void {
    $note = Note::query()->updateOrCreate(['body' => 'from B'], ['views' => 9]);

    expect($note->wasRecentlyCreated)->toBeTrue()->and($note->administration_id)->toBe($this->a->id);
});

it('changes nothing through a model that pretends to be a stored record', function (): void {
    $forged = new Note()->setRawAttributes(['id' => $this->noteOfB->id], true);
    $forged->exists = true;
    $forged->fill(['body' => 'stolen'])->save();
    $forged->forceDelete();

    expect(Note::query()->count())->toBe(1);
});

it('refuses to write to another administration', function (Closure $attack): void {
    expect(fn (): mixed => $attack->call($this))->toThrow(OtherAdministration::class);
})->with([
    'create' => fn () => Note::query()->create(['body' => 'x', 'administration_id' => $this->b->id]),
    'saveQuietly' => fn () => new Note(['body' => 'x', 'administration_id' => $this->b->id])->saveQuietly(),
    'insert' => fn () => Note::query()->insert([['body' => 'x'], ['body' => 'y', 'administration_id' => $this->b->id]]),
    'insert, other case' => fn () => Note::query()->insert(['body' => 'x', 'ADMINISTRATION_ID' => $this->b->id]),
    'insertOrIgnore' => fn () => Note::query()->insertOrIgnore(['body' => 'x', 'administration_id' => $this->b->id]),
    'insertOrIgnoreReturning' => fn () => Note::query()->toBase()->insertOrIgnoreReturning(['body' => 'x', 'administration_id' => $this->b->id]),
    'insertGetId' => fn () => Note::query()->insertGetId(['body' => 'x', 'administration_id' => $this->b->id]),
    'insert of null' => fn () => Note::query()->insert(['body' => 'x', 'administration_id' => null]),
    'replicate' => fn () => $this->noteOfB->replicate()->save(),
    'move' => fn () => $this->noteOfA->update(['administration_id' => $this->b->id]),
    'move quietly' => fn () => $this->noteOfA->forceFill(['administration_id' => $this->b->id])->saveQuietly(),
    'move in bulk' => fn () => Note::query()->update(['administration_id' => $this->b->id]),
    'move in bulk, qualified' => fn () => Note::query()->update(['notes.administration_id' => $this->b->id]),
    'move by increment' => fn () => Note::query()->increment('administration_id'),
    'move next to an increment' => fn () => $this->noteOfA->increment('views', 1, ['administration_id' => $this->b->id]),
    'save' => fn () => $this->noteOfB->update(['body' => 'stolen']),
    'save after relabelling' => fn () => $this->noteOfB->update(['administration_id' => $this->a->id]),
    'increment' => fn () => $this->noteOfB->increment('views'),
    'delete' => fn () => $this->noteOfB->delete(),
    'forceDelete' => fn () => $this->noteOfB->forceDelete(),
]);

it('refuses statements that could reach every administration', function (Closure $attack): void {
    expect(fn (): mixed => $attack->call($this))->toThrow(LogicException::class, 'administration');
})->with([
    'upsert over a record of B' => fn () => Note::query()->upsert(['id' => $this->noteOfB->id, 'body' => 'stolen'], ['id'], ['body']),
    'truncate' => fn () => Note::query()->truncate(),
    'insertUsing' => fn () => Note::query()->insertUsing(['body'], Note::query()->select('body')),
    'insertOrIgnoreUsing' => fn () => Note::query()->insertOrIgnoreUsing(['body'], Note::query()->select('body')),
    'updateFrom' => fn () => Note::query()->updateFrom(['body' => 'stolen']),
]);

it('follows the administration that is current when a query runs', function (): void {
    $query = Note::query();
    $rows = Note::query()->cursor();

    $this->in($this->b, function () use ($query, $rows): void {
        expect($query->pluck('body')->all())->toBe(['from B'])
            ->and($rows->all())->toBe([]);
    });
});

it('fails without an administration (DATA-1)', function (Closure $use): void {
    app(CurrentAdministration::class)->set(null);

    expect(fn (): mixed => $use->call($this))->toThrow(NoCurrentAdministration::class);
})->with([
    'read' => fn () => Note::all(),
    'read without scopes' => fn () => Note::query()->withoutGlobalScopes()->get(),
    'exists' => fn () => new Note()->newQueryWithoutScopes()->getQuery()->exists(),
    'create' => fn () => Note::query()->create(['body' => 'x']),
    'create with an administration' => fn () => Note::query()->create(['body' => 'x', 'administration_id' => $this->b->id]),
    'insert' => fn () => Note::query()->insert(['body' => 'x']),
    'update' => fn () => Note::query()->update(['body' => 'x']),
    'save' => fn () => $this->noteOfB->update(['body' => 'x']),
    'delete' => fn () => new Note()->newQueryWithoutScopes()->forceDelete(),
]);

it('reads administrations themselves without a current administration', function (): void {
    app(CurrentAdministration::class)->set(null);

    expect(Administration::query()->count())->toBe(2);
});
