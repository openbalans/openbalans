<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Tests\Support\Administrations\Note;

/** @implements Action<CreateNoteInput, NoteOutput> */
#[Operation('notes.create', Permission::Propose)]
final readonly class CreateNote implements Action
{
    protected function handle(CreateNoteInput $input, Changes $changes): NoteOutput
    {
        $note = Note::query()->create(['body' => $input->body, 'views' => $input->views ?? 0]);
        $changes->of('note', $note->id)->changed('body', null, $note->body);

        return new NoteOutput($note->id, $note->body);
    }
}
