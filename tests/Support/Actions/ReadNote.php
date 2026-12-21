<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Tests\Support\Administrations\Note;

/** @implements Action<NoteInput, NoteOutput> */
#[Operation('notes.read', Permission::Read)]
final readonly class ReadNote implements Action
{
    protected function handle(NoteInput $input, Changes $changes): NoteOutput
    {
        $note = Note::query()->findOrFail($input->id);
        $changes->of('note', $note->id);

        return new NoteOutput($note->id, $note->body);
    }
}
