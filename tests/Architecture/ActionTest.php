<?php

declare(strict_types=1);

use Example\Ping\Actions\Ping;
use Openbalans\Core\Actions\Members\ChangeRole;
use Openbalans\Core\Actions\Probes\AccountProbe;
use Openbalans\Core\Actions\Probes\InstallationProbe;
use Openbalans\Core\Administrations\AdministrationQuery;
use Openbalans\Core\Administrations\WriteAccess;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\CoreServiceProvider;
use Openbalans\Core\Installation\InstallationRights;
use Openbalans\Core\Invitations\InvitationLinks;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Members\Access;
use Openbalans\Core\Models\LoggedAction;
use Openbalans\Core\Runner\ActionLog;
use Openbalans\Core\Runner\ActionRunner;
use Openbalans\Core\Runner\Definition;
use Openbalans\Core\Runner\InvalidAction;
use Openbalans\Core\Runner\PlainData;
use Symfony\Component\Finder\Finder;
use Tests\Fixtures\Actions\BadName;
use Tests\Fixtures\Actions\ChildAction;
use Tests\Fixtures\Actions\CoreName;
use Tests\Fixtures\Actions\NoOperation;
use Tests\Fixtures\Actions\NotFinal;
use Tests\Fixtures\Actions\NoWork;
use Tests\Fixtures\Actions\OtherSecond;
use Tests\Fixtures\Actions\OutsideCore;
use Tests\Fixtures\Actions\OwnerOutside;
use Tests\Fixtures\Actions\PostsOutside;
use Tests\Fixtures\Actions\PublicWork;
use Tests\Fixtures\Actions\ReturnsModel;
use Tests\Fixtures\Actions\ReturnsModelInside;
use Tests\Fixtures\Actions\RightInside;
use Tests\Fixtures\Actions\SideDoor;
use Tests\Fixtures\Actions\StaticWork;
use Tests\Fixtures\Actions\TakesChangeable;
use Tests\Fixtures\Actions\TakesEmptyList;
use Tests\Fixtures\Actions\TakesFraction;
use Tests\Fixtures\Actions\TakesHiddenField;
use Tests\Fixtures\Actions\TakesHugeList;
use Tests\Fixtures\Actions\TakesListOfLists;
use Tests\Fixtures\Actions\TakesLostParameter;
use Tests\Fixtures\Actions\TakesModel;
use Tests\Fixtures\Actions\TakesNumberedOption;
use Tests\Fixtures\Actions\TakesUnlimitedText;
use Tests\Fixtures\Actions\TakesUnnamedList;
use Tests\Fixtures\Actions\TooMany;
use Tests\Fixtures\Actions\Untyped;
use Tests\Support\Actions\ActionClasses;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\CreateNoteInput;
use Tests\Support\Actions\DeleteNote;
use Tests\Support\Actions\NoteInput;
use Tests\Support\Actions\NoteOutput;
use Tests\Support\Actions\Probe;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNote;
use Tests\Support\SourceCode;

require_once __DIR__.'/../Fixtures/Actions/broken.php';
require_once __DIR__.'/../Support/Installation/probes.php';

$root = dirname(__DIR__, 2);
$sources = ActionClasses::directories($root);
$everywhere = [$root.'/core', $root.'/extensions'];

/** @param list<class-string> $actions */
$unproven = (fn (array $actions, string ...$code): array => array_values(array_diff($actions, ...array_map(ActionClasses::provenIn(...), array_values($code)))));

it('has only well-formed actions with a unique name, in the Actions namespace (ARC-2)', function () use ($sources): void {
    $actions = ActionClasses::in($sources);
    $names = array_map(fn (string $action): string => Definition::of($action)->operation->name, $actions);

    expect(array_unique($names))->toBe($names)
        ->and(preg_grep('/^\w+\\\\\w+\\\\(Ledger\\\\)?Actions\\\\/', $actions, PREG_GREP_INVERT))->toBe([]);
});

it('keeps the names of the core for the core, so an extension cannot pass for one (ARC-1)', function () use ($sources): void {
    $prefixes = array_map(fn (string $action): string => explode('.', Definition::of($action)->operation->name)[0], array_values(preg_grep('/^Openbalans\\\\Core\\\\/', ActionClasses::in($sources))));

    expect(array_values(array_diff(array_unique($prefixes), Definition::CORE_PREFIXES)))->toBe([]);
});

it('has only plain data as input and output (ARC-2)', function () use ($sources): void {
    array_map(PlainData::input(...), ActionClasses::in($sources, Input::class));
    array_map(PlainData::output(...), ActionClasses::in($sources, Output::class));
})->throwsNoExceptions();

it('proves every action of the core and the extensions through every entry point (ARC-2)', function () use ($sources, $unproven, $root): void {
    $tests = array_map(fn (SplFileInfo $file): string => (string) file_get_contents($file->getPathname()), iterator_to_array(
        Finder::create()->files()->name('*Test.php')->in($root.'/tests/Feature'), false,
    ));

    expect($unproven(ActionClasses::in($sources), ...$tests))->toBe([], 'Call SameEverywhere::prove() for these actions.');
});

/** @param list<class-string> $actions */
$outsideAdministration = fn (array $actions): array => array_values(array_filter($actions, fn (string $action): bool => Definition::of($action)->operation->scope !== Scope::Administration));

it('keeps extensions inside an administration (ARC-1)', function () use ($outsideAdministration, $sources): void {
    $extensions = array_values(preg_grep('~/extensions/~', $sources));

    expect($extensions === [] ? [] : $outsideAdministration(ActionClasses::in($extensions)))->toBe([]);
});

it('lets only an owner change people or roles in an administration, which no extension can (SEC-5, ADR-0017)', function () use ($sources): void {
    $open = [];

    foreach (ActionClasses::in($sources) as $action) {
        $operation = Definition::of($action)->operation;

        if (str_starts_with($action, 'Openbalans\\Core\\Actions\\Members\\') && $operation->scope === Scope::Administration && $operation->permission !== Permission::Read && ! $operation->needsOwner) {
            $open[] = $operation->name;
        }
    }

    expect($open)->toBe([])
        ->and(Definition::of(ChangeRole::class)->operation->needsOwner)->toBeTrue();
});

it('reports an action that works outside an administration (ARC-1)', function () use ($outsideAdministration): void {
    expect($outsideAdministration([CreateNote::class, InstallationProbe::class, AccountProbe::class]))->toBe([InstallationProbe::class, AccountProbe::class]);
});

it('finds the actions of an extension too (ARC-1)', function () use ($unproven): void {
    $actions = ActionClasses::in(ActionClasses::directories(__DIR__.'/../Fixtures/Repository'));

    expect($unproven($actions, '<?php'))->toBe([Ping::class])
        ->and(Definition::of(Ping::class)->operation->name)->toBe('ping.read')
        ->and(ActionClasses::directories(dirname(__DIR__, 2)))->toContain(dirname(__DIR__, 2).'/core/src');
});

it('proves actions through every entry point, not a selection (ARC-2)', function () use ($root): void {
    $found = [];

    foreach (Finder::create()->files()->name('*.php')->notName('SameEverywhereTest.php')->in([$root.'/tests/Feature']) as $file) {
        if (str_contains($file->getContents(), 'SameEverywhere::through')) {
            $found[] = $file->getFilename();
        }
    }

    expect($found)->toBe([]);
});

it('reports an action without such a proof', function () use ($unproven): void {
    $code = <<<'CODE'
        <?php
        use Tests\Support\Actions\CreateNote;
        use Tests\Support\Actions\ReadNote as Read;
        use Tests\Support\Actions\DeleteNote;
        SameEverywhere::prove(CreateNote::class, []);
        SameEverywhere::prove(
            action: Read::class,
        );
        SameEverywhere::prove(\Tests\Support\Actions\Probe::class);
        // SameEverywhere::prove(DeleteNote::class, []);
        SameEverywhere::prove(DeleteNote::class, ['id' => max(1, 2)], new Refused(Refused::NOT_FOUND));
        SameEverywhere::through([new ScreenFixture], DeleteNote::class, []);
        CODE;

    expect($unproven([CreateNote::class, ReadNote::class, DeleteNote::class, Probe::class, RenameNote::class], $code, '<?php'))
        ->toBe([DeleteNote::class, RenameNote::class])
        ->and(ActionClasses::in([__DIR__.'/../Support/Actions']))->toContain(CreateNote::class, RenameNote::class);
});

it('accepts a well-formed action', function (): void {
    $definition = Definition::of(CreateNote::class);

    expect([$definition->operation->name, $definition->input, $definition->output])->toBe(['notes.create', CreateNoteInput::class, NoteOutput::class]);
});

it('refuses a broken action, also at run time in an extension (ARC-1)', function (string $action, string $problem): void {
    expect(fn (): Definition => Definition::of($action))->toThrow(InvalidAction::class, $problem);
})->with([
    'not an action' => [stdClass::class, 'Action'],
    'unknown class' => ['Nowhere', 'Action'],
    'not final' => [NotFinal::class, 'final'],
    'no attribute' => [NoOperation::class, 'Operation'],
    'bad name' => [BadName::class, 'name'],
    'work that anyone can call' => [PublicWork::class, 'public'],
    'other public method' => [SideDoor::class, 'public'],
    'no work' => [NoWork::class, 'handle'],
    'static work' => [StaticWork::class, 'static'],
    'takes a model' => [TakesModel::class, 'Input'],
    'returns a model' => [ReturnsModel::class, 'Output'],
    'no types' => [Untyped::class, 'Input'],
    'too many parameters' => [TooMany::class, 'Changes'],
    'other second parameter' => [OtherSecond::class, 'Changes'],
    'model inside the output' => [ReturnsModelInside::class, 'plain'],
    'text without a maximum' => [TakesUnlimitedText::class, 'Text'],
    'floating point' => [TakesFraction::class, 'plain'],
    'hidden field' => [TakesHiddenField::class, 'public'],
    'parameter that is not a field' => [TakesLostParameter::class, 'other values'],
    'parent class with the work' => [ChildAction::class, 'extend'],
    'option with a number' => [TakesNumberedOption::class, 'text'],
    'right in an administration' => [RightInside::class, 'installation right'],
    'owner of the installation' => [OwnerOutside::class, 'owner'],
    'posting outside an administration' => [PostsOutside::class, 'read or manage'],
    'outside an administration, not in the core' => [OutsideCore::class, 'core'],
    'name of the core outside the core' => [CoreName::class, 'reserved'],
    'list without a type' => [TakesUnnamedList::class, 'ListOf'],
    'list of lists' => [TakesListOfLists::class, 'list inside a list'],
    'list without room' => [TakesEmptyList::class, 'between 1 and 1000'],
    'list without a real limit' => [TakesHugeList::class, 'between 1 and 1000'],
    'changeable input' => [TakesChangeable::class, 'readonly'],
]);

it('cannot run the work of an action without the runner', function (Closure $call): void {
    expect($call)->toThrow(Error::class, 'protected method');
})->with([
    'from outside' => [fn (): NoteOutput => new ReadNote()->handle(new NoteInput(1))],
    'from another action' => [function (): void {
        $other = Closure::bind(fn (): NoteOutput => new ReadNote()->handle(new NoteInput(1)), null, DeleteNote::class);
        $other();
    }],
]);

$wayAroundRunner = new SourceCode(
    name: '~^\\\\?Reflection[A-Z]\w+$|^bindTo$~',
    text: '~^$a~',
    code: '~Closure::bind$|(?<!\$this)(?<!app)(?<!app\(\))(?<!container)->call$~',
);

it('opens no protected work outside the runner (ARC-2)', function () use ($wayAroundRunner, $everywhere): void {
    expect(array_keys($wayAroundRunner->in($everywhere)))->toBe([
        'core/src/Runner/Definition.php',
        'core/src/Runner/InputReader.php',
        'core/src/Runner/PlainData.php',
    ]);
});

it('reports a way around the runner (ARC-2)', function (string $code) use ($wayAroundRunner): void {
    expect($wayAroundRunner->violations("<?php {$code}"))->not->toBe([]);
})->with([
    'reflection' => 'new \ReflectionMethod($action, "handle")->invoke($action, $input);',
    'reflection, imported' => 'use ReflectionClass;',
    'bound closure' => '\Closure::bind(fn () => $this->handle($input), $action, $action::class)();',
    'bound closure, method' => '$closure->bindTo($action, $action);',
    'called closure' => '$closure->call($action);',
    'called closure, inline' => '(fn () => $this->handle($input))->call($action);',
]);

it('accepts other methods named call', function (string $code) use ($wayAroundRunner): void {
    expect($wayAroundRunner->violations("<?php {$code}"))->toBe([]);
})->with(['$this->call("migrate");', '$this->app->call($callback);', 'app()->call($callback);', '$container->call($callback);']);

$knowsTheEntrance = new SourceCode(
    name: <<<'REGEX'
        ~(^|\\)(Trace|Entrance|EntryPoint|Requester|CurrentAdministration|Transaction|LoggedAction|ActionLog|WriteAccess)$
        |Facades\\(Auth|Request|Session|Cookie|Route|Http|Mail|Notification|Broadcast|Process|Redis|Response)$
        |^\\?Illuminate\\(Http|Auth|Session|Console|Mail|Notifications)(\\|$)
        |^(request|auth|session|cookie|response|redirect)$~x
        REGEX,
    text: '~^$a~',
    code: '~^$a~',
);

it('has actions that do not know their entry point and reach nothing outside the database (ARC-2, QUE-1)', function () use ($knowsTheEntrance, $sources): void {
    $files = array_map(fn (string $action): string => (string) new ReflectionClass($action)->getFileName(), ActionClasses::in($sources));

    foreach ($files as $file) {
        expect($knowsTheEntrance->violations((string) file_get_contents($file)))->toBe([], $file);
    }
});

it('reports an action that knows its entry point or reaches outside (ARC-2, QUE-1)', function (string $code) use ($knowsTheEntrance): void {
    expect($knowsTheEntrance->violations("<?php {$code}"))->not->toBe([]);
})->with([
    'use Openbalans\Core\Trace;',
    'use Openbalans\Core\Actions\{Entrance, EntryPoint};',
    'use Illuminate\Support\Facades\Auth;',
    'use Illuminate\Http\Request;',
    'use Illuminate\Support\Facades\Http;',
    'use Illuminate\Support\Facades\Mail;',
    '$user = auth()->user();',
]);

arch('only the runner writes the log (AUD-1)')->expect(LoggedAction::class)->toOnlyBeUsedIn(ActionLog::class);

arch('only the runner opens administration data for writing (ARC-2)')
    ->expect(WriteAccess::class)
    ->toOnlyBeUsedIn([ActionRunner::class, ActionLog::class, AdministrationQuery::class, Access::class, InstallationRights::class, Invitations::class, InvitationLinks::class, CoreServiceProvider::class]);

$coreModels = new SourceCode(name: '~^\\\\?Openbalans\\\\Core\\\\(Ledger\\\\)?(Models|\{)~', text: '~^$a~', code: '~Openbalans\\\\Core\\\\(Ledger\\\\)?\{?(Ledger\\\\)?Models~');

it('uses no models in extensions, views and routes, where a change would skip the runner (ARC-2)', function () use ($coreModels, $root): void {
    expect($coreModels->in([$root.'/extensions', $root.'/core/src/Ui', $root.'/core/resources', $root.'/core/routes']))->toBe([]);
});

it('reports a model outside the core (ARC-2)', function (string $code) use ($coreModels): void {
    expect($coreModels->violations("<?php {$code}"))->not->toBe([]);
})->with(['use Openbalans\Core\Ledger\Models\Entry;', '\Openbalans\Core\Models\Administration::query();', 'use Openbalans\Core\Ledger\{Models\Entry};', 'use Openbalans\Core\{Ledger\Models\Entry};']);
