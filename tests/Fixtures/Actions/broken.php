<?php

declare(strict_types=1);

namespace Tests\Fixtures\Actions;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\ListOf;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Tests\Support\Actions\ListInput;
use Tests\Support\Actions\NoteInput;
use Tests\Support\Actions\NoteOutput;
use Tests\Support\Administrations\Note;

#[Operation('broken.open', Permission::Read)]
class NotFinal implements Action
{
    protected function handle(NoteInput $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

final class NoOperation implements Action
{
    protected function handle(NoteInput $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

#[Operation('Broken name', Permission::Read)]
final class BadName implements Action
{
    protected function handle(NoteInput $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

#[Operation('broken.public', Permission::Read)]
final class PublicWork implements Action
{
    public function handle(NoteInput $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

#[Operation('broken.side_door', Permission::Read)]
final class SideDoor implements Action
{
    public static function now(): string
    {
        return 'done';
    }

    protected function handle(NoteInput $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

#[Operation('broken.no_work', Permission::Read)]
final class NoWork implements Action {}

#[Operation('broken.static', Permission::Read)]
final class StaticWork implements Action
{
    protected static function handle(NoteInput $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

#[Operation('broken.takes_model', Permission::Read)]
final class TakesModel implements Action
{
    protected function handle(Note $note): NoteOutput
    {
        return new NoteOutput($note->id, '');
    }
}

#[Operation('broken.returns_model', Permission::Read)]
final class ReturnsModel implements Action
{
    protected function handle(NoteInput $input): Note
    {
        return new Note(['id' => $input->id]);
    }
}

#[Operation('broken.untyped', Permission::Read)]
final class Untyped implements Action
{
    protected function handle($input)
    {
        return $input;
    }
}

#[Operation('broken.too_many', Permission::Read)]
final class TooMany implements Action
{
    protected function handle(NoteInput $input, Changes $changes, string $entryPoint): NoteOutput
    {
        return new NoteOutput($input->id, $entryPoint);
    }
}

#[Operation('broken.other_second', Permission::Read)]
final class OtherSecond implements Action
{
    protected function handle(NoteInput $input, Note $note): NoteOutput
    {
        return new NoteOutput($input->id, $note->body);
    }
}

final readonly class ModelInside implements Output
{
    public function __construct(public Note $note) {}
}

#[Operation('broken.model_inside', Permission::Read)]
final class ReturnsModelInside implements Action
{
    protected function handle(NoteInput $input): ModelInside
    {
        return new ModelInside(new Note(['id' => $input->id]));
    }
}

final readonly class UnlimitedText implements Input
{
    public function __construct(public string $body) {}
}

#[Operation('broken.unlimited', Permission::Read)]
final class TakesUnlimitedText implements Action
{
    protected function handle(UnlimitedText $input): NoteOutput
    {
        return new NoteOutput(0, $input->body);
    }
}

final readonly class Fraction implements Input
{
    public function __construct(public float $amount) {}
}

#[Operation('broken.fraction', Permission::Read)]
final class TakesFraction implements Action
{
    protected function handle(Fraction $input): NoteOutput
    {
        return new NoteOutput((int) $input->amount, '');
    }
}

final readonly class HiddenField implements Input
{
    public function __construct(private int $id) {}

    public function id(): int
    {
        return $this->id;
    }
}

#[Operation('broken.hidden_field', Permission::Read)]
final class TakesHiddenField implements Action
{
    protected function handle(HiddenField $input): NoteOutput
    {
        return new NoteOutput($input->id(), '');
    }
}

final class Changeable implements Input
{
    public function __construct(public int $id) {}
}

#[Operation('broken.changeable', Permission::Read)]
final class TakesChangeable implements Action
{
    protected function handle(Changeable $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

final readonly class LostParameter implements Input
{
    public int $id;

    public function __construct(int $number)
    {
        $this->id = $number + 1;
    }
}

#[Operation('broken.lost_parameter', Permission::Read)]
final class TakesLostParameter implements Action
{
    protected function handle(LostParameter $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

abstract class SharedWork implements Action
{
    protected function handle(NoteInput $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

#[Operation('broken.child', Permission::Read)]
final class ChildAction extends SharedWork {}

enum Number: int
{
    case One = 1;
}

final readonly class NumberedOption implements Input
{
    public function __construct(public Number $number) {}
}

#[Operation('broken.numbered', Permission::Read)]
final class TakesNumberedOption implements Action
{
    protected function handle(NumberedOption $input): NoteOutput
    {
        return new NoteOutput($input->number->value, '');
    }
}

final readonly class AnyList implements Output
{
    /** @param array<mixed> $items */
    public function __construct(public array $items) {}
}

/** @implements Action<NoteInput, AnyList> */
#[Operation('broken.hidden_model', Permission::Read)]
final class HidesModel implements Action
{
    protected function handle(NoteInput $input, Changes $changes): AnyList
    {
        $changes->of('note', $input->id);

        return new AnyList(['fine' => [1, 'x', null, true], 'nested' => [new NoteOutput(1, 'x'), [new Note]]]);
    }
}

trait DoesNothing
{
    protected function handle(NoteInput $input): NoteOutput
    {
        return new NoteOutput($input->id, '');
    }
}

#[Operation('broken.right_inside', Permission::Read, installationRight: InstallationRight::ManageInstallation)]
final class RightInside implements Action
{
    use DoesNothing;
}

#[Operation('broken.owner_outside', Permission::Manage, needsOwner: true, scope: Scope::Account)]
final class OwnerOutside implements Action
{
    use DoesNothing;
}

#[Operation('broken.posts_outside', Permission::Post, scope: Scope::Account)]
final class PostsOutside implements Action
{
    use DoesNothing;
}

#[Operation('broken.outside_core', Permission::Manage, scope: Scope::Account)]
final class OutsideCore implements Action
{
    use DoesNothing;
}

final readonly class UnnamedList implements Input
{
    /** @param array<mixed> $items */
    public function __construct(public array $items) {}
}

#[Operation('broken.unnamed_list', Permission::Read)]
final class TakesUnnamedList implements Action
{
    protected function handle(UnnamedList $input): NoteOutput
    {
        return new NoteOutput(count($input->items), '');
    }
}

final readonly class ListOfLists implements Input
{
    /** @param list<ListInput> $items */
    public function __construct(#[ListOf(ListInput::class, max: 2)] public array $items) {}
}

#[Operation('broken.list_of_lists', Permission::Read)]
final class TakesListOfLists implements Action
{
    protected function handle(ListOfLists $input): NoteOutput
    {
        return new NoteOutput(count($input->items), '');
    }
}

final readonly class EmptyList implements Input
{
    /** @param list<NoteInput> $items */
    public function __construct(#[ListOf(NoteInput::class, max: 0)] public array $items) {}
}

#[Operation('broken.empty_list', Permission::Read)]
final class TakesEmptyList implements Action
{
    protected function handle(EmptyList $input): NoteOutput
    {
        return new NoteOutput(count($input->items), '');
    }
}

final readonly class HugeList implements Input
{
    /** @param list<NoteInput> $items */
    public function __construct(#[ListOf(NoteInput::class, max: 1001)] public array $items) {}
}

#[Operation('broken.huge_list', Permission::Read)]
final class TakesHugeList implements Action
{
    protected function handle(HugeList $input): NoteOutput
    {
        return new NoteOutput(count($input->items), '');
    }
}

#[Operation('extensions.enable', Permission::Read)]
final class CoreName implements Action
{
    use DoesNothing;
}
