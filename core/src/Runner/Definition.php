<?php

declare(strict_types=1);

namespace Openbalans\Core\Runner;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;

/** Reads an action and refuses it when its work could be reached without the runner, or when it uses models. */
final readonly class Definition
{
    /** The first part of the name of every action of the core. Elsewhere it would pass for the core in logs and on screens. */
    public const array CORE_PREFIXES = [
        'account', 'accounts', 'administrations', 'agents', 'entries', 'extensions', 'fiscal_years', 'installation', 'invitations', 'journals', 'ledger', 'members', 'sign_in', 'users',
    ];

    /**
     * @param  class-string  $action
     * @param  class-string<Input>  $input
     * @param  class-string<Output>  $output
     */
    private function __construct(
        private string $action,
        public Operation $operation,
        public string $input,
        public string $output,
        private ReflectionMethod $handle,
    ) {}

    public static function of(string $action): self
    {
        if (! is_subclass_of($action, Action::class)) {
            throw new InvalidAction($action, 'does not implement Action.');
        }

        $class = new ReflectionClass($action);
        $public = array_filter($class->getMethods(ReflectionMethod::IS_PUBLIC), fn (ReflectionMethod $method): bool => ! $method->isConstructor());

        if (! $class->isFinal()) {
            throw new InvalidAction($action, 'has to be final.');
        }

        if ($class->getParentClass() !== false) {
            throw new InvalidAction($action, 'cannot extend a class, because the other children could call its work.');
        }

        if ($public !== []) {
            throw new InvalidAction($action, 'has a public method next to its constructor, which skips the runner.');
        }

        if (! $class->hasMethod('handle') || $class->getMethod('handle')->isStatic()) {
            throw new InvalidAction($action, 'needs a protected method handle that is not static.');
        }

        $handle = $class->getMethod('handle');

        return new self($action, self::operation($class), self::input($handle), self::output($handle), $handle);
    }

    /** Only ActionRunner calls this. Every try gets a new action, so nothing is left of the previous one. */
    public function run(Input $input, Changes $changes): Output
    {
        $action = app($this->action);
        $output = is_object($action) ? $this->handle->invoke($action, $input, $changes) : null;

        if (! $output instanceof $this->output) {
            throw new InvalidAction($this->action, 'did not return its output.');
        }

        if (! PlainData::isPlain($output)) {
            throw new InvalidAction($this->action, 'returned a list with more than plain data.');
        }

        return $output;
    }

    /** @param  ReflectionClass<covariant object>  $class */
    private static function operation(ReflectionClass $class): Operation
    {
        $operation = ($class->getAttributes(Operation::class)[0] ?? throw new InvalidAction($class->name, 'needs the attribute Operation.'))->newInstance();

        if (preg_match('/^(?=.{1,100}$)[a-z][a-z_]*(\.[a-z][a-z_]*)+$/D', $operation->name) !== 1) {
            throw new InvalidAction($class->name, 'needs a name such as "entries.reverse".');
        }

        $isCore = preg_match('/^Openbalans\\\\Core\\\\/', $class->name) === 1;
        $problem = match (true) {
            ! $isCore && in_array(explode('.', $operation->name)[0], self::CORE_PREFIXES, true) => 'has a name that is reserved for the core.',
            $operation->installationRight !== null && $operation->scope !== Scope::Installation => 'names an installation right, which only the scope Installation has.',
            $operation->scope === Scope::Administration => null,
            $operation->needsOwner => 'needs an owner, which only an administration has.',
            ! in_array($operation->permission, [Permission::Read, Permission::Manage], true) => 'can only read or manage outside an administration.',
            ! $isCore => 'can only work inside an administration, because it is not part of the core.',
            default => null,
        };

        return $problem === null ? $operation : throw new InvalidAction($class->name, $problem);
    }

    /** @return class-string<Input> */
    private static function input(ReflectionMethod $handle): string
    {
        $types = array_map(fn (ReflectionParameter $parameter): string => PlainData::name($parameter->getType()), $handle->getParameters());
        $input = $types[0] ?? '';

        if (! is_subclass_of($input, Input::class)) {
            throw new InvalidAction($handle->class, 'needs an Input as the first parameter of handle.');
        }

        if (! in_array(array_slice($types, 1), [[], [Changes::class]], true)) {
            throw new InvalidAction($handle->class, 'can only take Changes as the second parameter of handle.');
        }

        PlainData::input($input);

        return $input;
    }

    /** @return class-string<Output> */
    private static function output(ReflectionMethod $handle): string
    {
        $output = PlainData::name($handle->getReturnType());

        if (! is_subclass_of($output, Output::class)) {
            throw new InvalidAction($handle->class, 'has to return an Output from handle.');
        }

        PlainData::output($output);

        return $output;
    }
}
