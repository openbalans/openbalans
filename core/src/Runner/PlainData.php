<?php

declare(strict_types=1);

namespace Openbalans\Core\Runner;

use BackedEnum;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\ListOf;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\Contracts\Actions\Text;
use ReflectionClass;
use ReflectionEnum;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use SensitiveParameter;

/** Keeps models and other objects out of the input and output of actions. */
final class PlainData
{
    /** Items in a list, so an input has a limit. */
    private const int MAX_ITEMS = 1000;

    /** @param  class-string<Input>  $class */
    public static function input(string $class): void
    {
        $fields = self::fields($class);
        $parameters = new ReflectionClass($class)->getConstructor()?->getParameters() ?? [];

        if (array_any($fields, fn (ReflectionProperty $field): bool => ! $field->isPromoted()) || count($fields) !== count($parameters)) {
            throw new InvalidAction($class, 'takes other values than its public fields.');
        }

        foreach ($fields as $field) {
            self::check($field, ['int', 'bool', 'string', 'array'], [BackedEnum::class]);
            self::checkList($field);

            if (self::name($field->getType()) === 'string' && [...$field->getAttributes(Text::class), ...$field->getAttributes(Secret::class)] === []) {
                throw new InvalidAction($class, "needs the attribute Text or Secret with a maximum on \${$field->getName()}.");
            }
        }

        // PHP keeps this attribute on the parameter only.
        foreach ($parameters as $parameter) {
            if ($parameter->getAttributes(Secret::class) !== [] && $parameter->getAttributes(SensitiveParameter::class) === []) {
                throw new InvalidAction($class, "needs the attribute SensitiveParameter on the secret \${$parameter->getName()}.");
            }
        }
    }

    /** @param  class-string<Output>  $class */
    public static function output(string $class): void
    {
        foreach (self::fields($class) as $field) {
            self::check($field, ['int', 'bool', 'string', 'array'], [BackedEnum::class, Output::class]);
        }
    }

    /** One level deep, so an input stays readable and its size has a limit. */
    private static function checkList(ReflectionProperty $field): void
    {
        $list = ($field->getAttributes(ListOf::class)[0] ?? null)?->newInstance();

        if ((self::name($field->getType()) === 'array') !== ($list !== null)) {
            throw new InvalidAction($field->class, "needs the attribute ListOf on an array, and only there: \${$field->getName()}.");
        }

        if ($list === null) {
            return;
        }

        if ($list->max < 1 || $list->max > self::MAX_ITEMS) {
            throw new InvalidAction($field->class, 'needs a maximum between 1 and '.self::MAX_ITEMS." on the list \${$field->getName()}.");
        }

        if (array_any(self::fields($list->item), fn (ReflectionProperty $item): bool => self::name($item->getType()) === 'array')) {
            throw new InvalidAction($field->class, "has a list inside a list in \${$field->getName()}.");
        }

        self::input($list->item);
    }

    /** The type of an array says nothing about what is in it, so the values are checked as well. */
    public static function isPlain(mixed $value): bool
    {
        return match (true) {
            $value instanceof Output => self::isPlain(get_object_vars($value)),
            is_array($value) => array_all($value, self::isPlain(...)),
            default => $value === null || is_int($value) || is_string($value) || is_bool($value) || $value instanceof BackedEnum,
        };
    }

    public static function name(?ReflectionType $type): string
    {
        return $type instanceof ReflectionNamedType ? $type->getName() : '';
    }

    /**
     * @param  class-string  $class
     * @return list<ReflectionProperty>
     */
    private static function fields(string $class): array
    {
        $reflection = new ReflectionClass($class);

        if (! $reflection->isFinal() || ! $reflection->isReadOnly()) {
            throw new InvalidAction($class, 'has to be final and readonly.');
        }

        return $reflection->getProperties();
    }

    /**
     * @param  list<string>  $builtin
     * @param  list<class-string>  $interfaces
     */
    private static function check(ReflectionProperty $field, array $builtin, array $interfaces): void
    {
        $type = self::name($field->getType());

        if (! $field->isPublic()) {
            throw new InvalidAction($field->class, "needs a public \${$field->getName()}.");
        }

        if (is_subclass_of($type, BackedEnum::class) && self::name(new ReflectionEnum($type)->getBackingType()) !== 'string') {
            throw new InvalidAction($field->class, "needs an enum backed by text for \${$field->getName()}.");
        }

        if (! in_array($type, $builtin, true) && ! array_any($interfaces, fn (string $interface): bool => is_subclass_of($type, $interface))) {
            throw new InvalidAction($field->class, "holds \${$field->getName()}, which is not plain data.");
        }
    }
}
