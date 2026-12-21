<?php

declare(strict_types=1);

namespace Tests\Support\Actions\EntryPoints;

use BackedEnum;
use Closure;
use LogicException;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;

/** What a test asks of every entry point. */
final readonly class ProvenCall
{
    /**
     * @param  class-string<Action<Input, Output>>  $action
     * @param  array<mixed>  $input
     * @param  int|null  $administration  null outside an administration
     */
    public function __construct(
        public string $action,
        public array $input,
        public ?string $reason,
        public Requester $requester,
        public ?int $administration,
    ) {}

    public function by(Requester $requester): self
    {
        return new self($this->action, $this->input, $this->reason, $requester, $this->administration);
    }

    /**
     * @param  array<mixed>  $input  as this entry point received it
     * @return array<string, mixed>
     */
    public function enter(EntryPoint $entryPoint, array $input, ?string $reason): array
    {
        return $this->during($entryPoint, fn (): array => $this->answer($input, $reason));
    }

    public function during(EntryPoint $entryPoint, Closure $callback): mixed
    {
        return $this->administration === null
            ? app(Entrance::class)->enterInstallation($entryPoint, $this->requester, $callback)
            : app(Entrance::class)->enter($entryPoint, $this->requester, $this->administration, $callback);
    }

    /**
     * @param  array<mixed>  $input
     * @return array<string, mixed>
     */
    public function answer(array $input, ?string $reason): array
    {
        return self::describe(fn (): Output => app(Runner::class)->run($this->action, $input, $reason));
    }

    /**
     * @param  Closure(): Output  $run
     * @return array<string, mixed>
     */
    public static function describe(Closure $run): array
    {
        try {
            return ['output' => self::plain($run())];
        } catch (Refused $refused) {
            return ['refusal' => $refused->refusal, 'fields' => $refused->fields];
        }
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Output => array_map(self::plain(...), get_object_vars($value)),
            $value instanceof BackedEnum => $value->value,
            is_array($value) => array_map(self::plain(...), $value),
            $value === null, is_int($value), is_string($value), is_bool($value) => $value,
            default => throw new LogicException('The output of an action holds '.get_debug_type($value).', which is not plain data.'),
        };
    }
}
