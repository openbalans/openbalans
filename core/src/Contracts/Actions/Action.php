<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

/**
 * One user operation (ARC-2): a final class with its work in a protected method, which only the Runner can reach.
 *
 *     /** @implements Action<RenameNoteInput, NoteOutput> *\/
 *     #[Operation('notes.rename', Permission::Post, needsReason: true)]
 *     final readonly class RenameNote implements Action
 *     {
 *         protected function handle(RenameNoteInput $input, Changes $changes): NoteOutput
 *         {
 *             $note = Note::query()->findOrFail($input->id);
 *             $changes->of('note', $note->id)->changed('body', $note->body, $input->body);
 *             $note->update(['body' => $input->body]);
 *
 *             return new NoteOutput($note->id, $note->body);
 *         }
 *     }
 *
 * Start it with $runner->run(RenameNote::class, ['id' => 5, 'body' => 'New'], 'Typing error'). Another action asks for the
 * Runner in its constructor.
 *
 * It belongs in the namespace Actions of its package. Every action names its subject with of(), also when it only reads.
 * findOrFail() becomes the refusal "not_found", and an action can refuse with a code of its own, such as
 * new Refused('period_closed'). The work can run again after a deadlock, so it does nothing outside the database.
 *
 * @template TInput of Input
 * @template TOutput of Output
 */
interface Action {}
