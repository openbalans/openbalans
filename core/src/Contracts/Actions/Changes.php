<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

use InvalidArgumentException;
use LogicException;

/** What an action tells the log (AUD-1). Nothing else is logged, so leave out secrets and shorten personal data, also bank account numbers (SEC-12). */
final class Changes
{
    private ?string $type = null;

    private ?string $id = null;

    /** @var array<string, array{old: string|int|bool|null, new: string|int|bool|null}> */
    private array $values = [];

    private ?string $outcome = null;

    private bool $isRepeat = false;

    public function of(string $type, int|string $id): self
    {
        if ($this->type !== null) {
            throw new LogicException('An action has one subject. Run an action per subject instead.');
        }

        if (preg_match('/^[a-z][a-z_]{0,49}$/D', $type) !== 1 || preg_match('/^[\w.-]{1,100}$/D', (string) $id) !== 1) {
            throw new InvalidArgumentException('A subject has a type such as "journal_entry", and an id of at most 100 letters, digits, dots, dashes and underscores.');
        }

        $this->type = $type;
        $this->id = (string) $id;

        return $this;
    }

    public function changed(string $field, string|int|bool|null $old, string|int|bool|null $new): self
    {
        if ($this->isRepeat) {
            throw new LogicException('A repeat changes nothing, so it has no changes for the log.');
        }

        $this->values[$field] = ['old' => array_key_exists($field, $this->values) ? $this->values[$field]['old'] : $old, 'new' => $new];

        return $this;
    }

    /**
     * For the core only: what really happened, as a fixed code, when the caller is told less. Only the security log has room for it.
     *
     * @param  bool  $isRepeat  the log has this already, for a stranger who goes on while waiting
     */
    public function concluded(string $outcome, bool $isRepeat = false): self
    {
        if (preg_match('/^[a-z][a-z_]{0,49}$/D', $outcome) !== 1) {
            throw new InvalidArgumentException('The code of an outcome has only lowercase letters and underscores, at most 50.');
        }

        $this->outcome = $outcome;
        $this->isRepeat = $isRepeat;

        return $this;
    }

    /** The log has this already: a retry that changed nothing, such as with the same idempotency key (API-3). */
    public function repeats(): self
    {
        if ($this->values !== []) {
            throw new LogicException('Something changed, so this is no repeat and the log needs it.');
        }

        $this->isRepeat = true;

        return $this;
    }

    /** @internal for the runner */
    public function outcome(): ?string
    {
        return $this->outcome;
    }

    /** @internal for the runner */
    public function isRepeat(): bool
    {
        return $this->isRepeat;
    }

    /**
     * @internal for the runner
     *
     * @return array{?string, ?string} type and id
     */
    public function subject(): array
    {
        return [$this->type, $this->id];
    }

    /**
     * @internal for the runner
     *
     * @return array<string, array{old: string|int|bool|null, new: string|int|bool|null}>
     */
    public function values(): array
    {
        return $this->values;
    }
}
