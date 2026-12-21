<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Closure;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Runner;

/**
 * Does what a test asks.
 *
 * @implements Action<NoteInput, NoteOutput>
 */
#[Operation('notes.read_probe', Permission::Read)]
final readonly class ReadProbe implements Action
{
    public function __construct(private Runner $runner) {}

    protected function handle(NoteInput $input, Changes $changes): NoteOutput
    {
        $work = app('probe');
        assert($work instanceof Closure);
        $work($changes, $this->runner, $input);

        return new NoteOutput($input->id, 'probed');
    }
}
