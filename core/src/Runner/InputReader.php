<?php

declare(strict_types=1);

namespace Openbalans\Core\Runner;

use BackedEnum;
use Illuminate\Support\Str;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\ListOf;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Utf16;
use ReflectionClass;
use ReflectionParameter;
use SensitiveParameter;

/**
 * Makes typed input from what an entry point received. Forms send only text, HTTP trims and other entry points do not,
 * so the differences are removed here instead of in each of them.
 */
final class InputReader
{
    private const int MAX_UNKNOWN = 10;

    /** Of the items of a list together, so that a long list gives a short answer. */
    private const int MAX_ERRORS = 50;

    /**
     * Control characters, line separators, and characters that are invisible or change the direction of the text around
     * them. The joiners U+200C and U+200D are allowed, because Persian, Hindi and emoji need them.
     */
    private const string UNSAFE = '/[\x{00}-\x{08}\x{0B}-\x{1F}\x{7F}-\x{9F}\x{AD}\x{061C}\x{180E}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2069}\x{3164}\x{FEFF}\x{E0000}-\x{E007F}]/u';

    /** @var array<string, string> */
    private array $errors = [];

    /** @param  array<mixed>  $values */
    private function __construct(#[SensitiveParameter] private readonly array $values) {}

    /**
     * @param  class-string<Input>  $class
     * @param  array<mixed>  $values
     */
    public static function read(string $class, #[SensitiveParameter] array $values): Input
    {
        $reader = new self($values);
        $arguments = [];

        foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $arguments[$parameter->getName()] = $reader->value($parameter);
        }

        // The names come from outside, so the answer holds a few of them, shortened and as valid UTF-8.
        foreach (array_slice(array_keys(array_diff_key($values, $arguments)), 0, self::MAX_UNKNOWN) as $name) {
            $reader->errors[mb_substr(mb_scrub((string) $name), 0, 50)] = 'unknown';
        }

        return $reader->errors === [] ? new $class(...$arguments) : throw new Refused(Refused::INVALID_INPUT, $reader->errors);
    }

    /** The reason of an action, with the same treatment as a text field. */
    public static function reason(?string $reason, bool $isRequired): ?string
    {
        $reader = new self([]);
        $reason = self::clean($reason);
        $reason = is_string($reason) ? $reader->text('reason', $reason, new Text(max: 1000, newlines: true)) : null;

        if ($reason === null && $isRequired) {
            $reader->errors += ['reason' => 'required'];
        }

        return $reader->errors === [] ? $reason : throw new Refused(Refused::INVALID_INPUT, $reader->errors);
    }

    private function value(ReflectionParameter $parameter): mixed
    {
        $name = $parameter->getName();
        $isGiven = array_key_exists($name, $this->values);

        if (! $isGiven && $parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        $secret = ($parameter->getAttributes(Secret::class)[0] ?? null)?->newInstance();

        if ($secret instanceof Secret) {
            $value = $this->values[$name] ?? null;

            return $isGiven && $parameter->allowsNull() && in_array($value, [null, ''], true) ? null : $this->secret($name, $value, $secret);
        }

        $value = self::clean($this->values[$name] ?? null);

        if ($value === null) {
            return $isGiven && $parameter->allowsNull() ? null : $this->error($name, 'required');
        }

        $type = PlainData::name($parameter->getType());

        return match (true) {
            $type === 'int' => $this->integer($value) ?? $this->error($name, 'wrong_type'),
            $type === 'array' => $this->list($name, $value, $parameter->getAttributes(ListOf::class)[0]->newInstance()),
            $type === 'bool' => $this->boolean($value) ?? $this->error($name, 'wrong_type'),
            is_subclass_of($type, BackedEnum::class) => $this->option($name, $value, $type),
            default => is_string($value)
                ? $this->text($name, $value, $parameter->getAttributes(Text::class)[0]->newInstance())
                : $this->error($name, 'wrong_type'),
        };
    }

    /** Nothing is trimmed, translated or refused in it: what somebody typed is what counts (ASVS 6.2.5 and 6.2.8). */
    private function secret(string $name, #[SensitiveParameter] mixed $value, Secret $limits): ?string
    {
        return match (true) {
            $value === null, $value === '' => $this->error($name, 'required'),
            ! is_string($value) => $this->error($name, 'wrong_type'),
            mb_strlen($value) > $limits->max => $this->error($name, 'too_long'),
            default => $value,
        };
    }

    /** Empty text is no value, as in Laravel's own middleware. Browsers send line ends as CRLF. */
    private static function clean(#[SensitiveParameter] mixed $value): mixed
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        $value = str_replace("\r\n", "\n", Str::trim($value));

        return $value === '' ? null : $value;
    }

    private function text(string $name, #[SensitiveParameter] string $value, Text $limits): ?string
    {
        $isValid = mb_check_encoding($value, 'UTF-8')
            && preg_match(self::UNSAFE, $value) !== 1
            && ($limits->newlines || ! str_contains($value, "\n"));

        return match (true) {
            ! $isValid => $this->error($name, 'invalid'),
            Utf16::length($value) > $limits->max => $this->error($name, 'too_long'),
            default => $value,
        };
    }

    private function integer(#[SensitiveParameter] mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && (string) (int) $value === $value) ? (int) $value : null;
    }

    private function boolean(#[SensitiveParameter] mixed $value): ?bool
    {
        return match ($value) {
            true, '1' => true,
            false, '0' => false,
            default => null,
        };
    }

    /** @param  class-string<BackedEnum>  $enum */
    private function option(string $name, #[SensitiveParameter] mixed $value, string $enum): ?BackedEnum
    {
        if ($value instanceof $enum) {
            return $value;
        }

        return is_string($value)
            ? $enum::tryFrom($value) ?? $this->error($name, 'invalid')
            : $this->error($name, 'wrong_type');
    }

    /** @return list<Input>|null */
    private function list(string $name, mixed $value, ListOf $list): ?array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return $this->error($name, 'wrong_type');
        }

        if (count($value) > $list->max) {
            return $this->error($name, 'too_long');
        }

        $items = [];

        foreach ($value as $index => $item) {
            if (count($this->errors) >= self::MAX_ERRORS) {
                break;
            }

            $values = $item instanceof $list->item ? get_object_vars($item) : $item;

            try {
                $items[] = is_array($values) ? self::read($list->item, $values) : $this->error("{$name}.{$index}", 'wrong_type');
            } catch (Refused $refused) {
                foreach (array_slice($refused->fields, 0, self::MAX_ERRORS - count($this->errors), true) as $field => $code) {
                    $this->errors["{$name}.{$index}.{$field}"] = $code;
                }
            }
        }

        return array_values(array_filter($items));
    }

    private function error(string $name, string $code): null
    {
        $this->errors[$name] = $code;

        return null;
    }
}
