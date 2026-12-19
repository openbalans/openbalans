<?php

declare(strict_types=1);

namespace Tests\Support\Administrations;

use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\WriteAccess;
use Openbalans\Platform\Models\Administration;

/** Two administrations with one note each, on a table that exists in tests only. */
trait UsesNotes
{
    use RefreshDatabase;

    private static bool $hasNotes = false;

    protected Administration $a;

    protected Administration $b;

    protected Note $noteOfA;

    protected Note $noteOfB;

    protected function beforeRefreshingDatabase(): void
    {
        $this->app->make('migrator')->path(__DIR__.'/migrations');

        if (! self::$hasNotes) {
            RefreshDatabaseState::$migrated = false;
            self::$hasNotes = true;
        }
    }

    protected function afterRefreshingDatabase(): void
    {
        $this->a = Administration::query()->create(['name' => 'Bakkerij A']);
        $this->b = Administration::query()->create(['name' => 'Garage B']);
        $create = fn (string $body): Note => app(WriteAccess::class)->during(true, fn (): Note => Note::query()->create(['body' => $body]));
        $this->noteOfA = $this->in($this->a, fn (): Note => $create('from A'));
        $this->noteOfB = $this->in($this->b, fn (): Note => $create('from B'));
    }

    /** For a test that writes without an action, because the models themselves are its subject. */
    protected function allowWrites(): void
    {
        $access = app(WriteAccess::class);
        Closure::bind(fn (): bool => $access->isAllowed = true, null, WriteAccess::class)();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function in(Administration $administration, Closure $callback): mixed
    {
        return app(CurrentAdministration::class)->run($administration->id, $callback);
    }

    /**
     * The real worker, which also forgets scoped instances between jobs. Measuring coverage needs more than its default memory.
     *
     * @param  array<string, mixed>  $options
     */
    protected function work(array $options = ['--stop-when-empty' => true]): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--sleep' => 0, '--memory' => 1024, ...$options])->assertSuccessful();
    }

    /** Reads around the models, to see what is really stored. */
    protected function assertNoteOfBIsUntouched(): void
    {
        $rows = DB::table('notes')->where('administration_id', $this->b->id)->get();

        expect($rows)->toHaveCount(1)
            ->and($rows[0]->body)->toBe('from B')
            ->and((int) $rows[0]->views)->toBe(0)
            ->and($rows[0]->deleted_at)->toBeNull();
    }
}
