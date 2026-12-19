<?php

declare(strict_types=1);

namespace Openbalans\Contracts\Actions;

use InvalidArgumentException;
use LogicException;

/** What an action tells the log (AUD-1). Nothing else is logged, so leave out secrets and shorten personal data, also bank account numbers (SEC-12). */
final class Changes
{
    private ?string $type = null;

    private ?string $id = null;

    /** @var array<string, array{old: string|int|bool|null, new: string|int|bool|null}> */
    private array $values = [];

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
        $this->values[$field] = ['old' => array_key_exists($field, $this->values) ? $this->values[$field]['old'] : $old, 'new' => $new];

        return $this;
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
