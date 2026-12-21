<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Tests\Support\Administrations\Note;

/** @implements Action<RenameNoteInput, NoteOutput> */
#[Operation('notes.rename', Permission::Post, needsReason: true)]
final readonly class RenameNote implements Action
{
    protected function handle(RenameNoteInput $input, Changes $changes): NoteOutput
    {
        $note = Note::query()->findOrFail($input->id);
        $changes->of('note', $note->id)->changed('body', $note->body, $input->body);
        $note->update(['body' => $input->body]);

        return new NoteOutput($note->id, $note->body);
    }
}
