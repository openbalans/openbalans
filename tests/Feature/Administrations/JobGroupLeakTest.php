<?php

declare(strict_types=1);

use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\NoCurrentAdministration;
use Tests\Support\Administrations\ReadNotes;
use Tests\Support\Administrations\UsesNotes;

pest()->use(UsesNotes::class);

beforeEach(function (): void {
    config(['queue.default' => 'database']);
    ReadNotes::$seen = [];
    ReadNotes::$failures = 0;
});

/** @return list<array{string, int|null, list<string>}> */
$seen = fn (): array => array_map(fn (array $seen): array => [$seen['event'], $seen['administration'], $seen['notes']], ReadNotes::$seen);

it('runs the callbacks of a batch in its own administration (DATA-2)', function () use ($seen): void {
    // The first job of both batches fails.
    ReadNotes::$failures = 2;

    foreach ([$this->a, $this->b] as $administration) {
        $this->in($administration, fn (): Batch => Bus::batch([new ReadNotes])
            ->catch(fn () => ReadNotes::record('catch'))
            ->finally(fn () => ReadNotes::record('finally'))
            ->dispatch());
    }
    foreach ([$this->a, $this->b] as $administration) {
        $this->in($administration, fn (): Batch => Bus::batch([new ReadNotes, new ReadNotes])
            ->then(fn () => ReadNotes::record('then'))
            ->finally(fn () => ReadNotes::record('finally'))
            ->dispatch());
    }

    $this->work();

    $of = fn (string $administration): array => array_column(array_filter($seen(), fn (array $row): bool => $row[1] === $this->{$administration}->id && $row[2] === ['from '.strtoupper($administration)]), 0);

    expect($of('a'))->toEqualCanonicalizing($events = ['handle', 'failed', 'catch', 'finally', 'handle', 'handle', 'then', 'finally'])
        ->and($of('b'))->toEqualCanonicalizing($events)
        ->and(ReadNotes::$seen)->toHaveCount(16)
        ->and(app(CurrentAdministration::class)->find())->toBeNull();
});

it('runs every job of a chain in its own administration (DATA-2)', function () use ($seen): void {
    foreach ([$this->a, $this->b] as $administration) {
        $this->in($administration, fn () => Bus::chain([new ReadNotes, new ReadNotes])->dispatch());
    }

    $this->work();

    expect($seen())->toBe([
        ['handle', $this->a->id, ['from A']],
        ['handle', $this->b->id, ['from B']],
        ['handle', $this->a->id, ['from A']],
        ['handle', $this->b->id, ['from B']],
    ]);
});

it('keeps the administration of a job that waits for a commit (DATA-2)', function () use ($seen): void {
    DB::transaction(function (): void {
        $this->in($this->a, fn () => dispatch(new ReadNotes)->afterCommit());
        app(CurrentAdministration::class)->set($this->b->id);

        expect(DB::table('jobs')->count())->toBe(0);
    });
    app(CurrentAdministration::class)->set(null);
    $this->work();

    expect($seen())->toBe([['handle', $this->a->id, ['from A']]]);
});

it('runs a synchronous job that waits for a commit in its own administration (DATA-2)', function (string $current) use ($seen): void {
    config(['queue.default' => 'sync']);
    $outer = $current === 'b' ? $this->b->id : null;

    DB::transaction(function () use ($outer): void {
        $this->in($this->a, fn () => dispatch(new ReadNotes)->afterCommit());
        app(CurrentAdministration::class)->set($outer);

        expect(ReadNotes::$seen)->toBe([]);
    });

    expect($seen())->toBe([['handle', $this->a->id, ['from A']]])
        ->and(app(CurrentAdministration::class)->find())->toBe($outer);
})->with(['B at the commit' => 'b', 'none at the commit' => 'none']);

it('does not lend the administration of the commit to a synchronous job without one', function (): void {
    config(['queue.default' => 'sync']);

    expect(fn () => DB::transaction(function (): void {
        dispatch(new ReadNotes)->afterCommit();
        app(CurrentAdministration::class)->set($this->b->id);
    }))->toThrow(NoCurrentAdministration::class)
        ->and(app(CurrentAdministration::class)->find())->toBe($this->b->id);
});

it('has no queue that makes its payload later or in another process (DATA-2)', function (string $connection): void {
    expect(fn () => Queue::connection($connection))->toThrow(InvalidArgumentException::class, 'has not been configured');
})->with(['deferred', 'background', 'failover']);
