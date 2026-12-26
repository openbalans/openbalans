<?php

declare(strict_types=1);

namespace Openbalans\Core\Administrations;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use LogicException;

/**
 * Keeps every statement of a model inside the current administration, also when the Eloquent scope was removed.
 */
final class AdministrationQuery extends Builder
{
    private const string COLUMN = 'administration_id';

    /** @var array{string, int, array<mixed>}|null the conditions as this class left them */
    private ?array $restricted = null;

    public function __construct(ConnectionInterface $connection, private readonly bool $isAppendOnly = false)
    {
        parent::__construct($connection);
    }

    public static function toId(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }

    /** Used for other tables, such as pivots, and for nested conditions. */
    public function newQuery(): Builder
    {
        return new Builder($this->connection, $this->grammar, $this->processor);
    }

    /** Laravel calls this right before it compiles any statement. */
    public function applyBeforeQueryCallbacks(): void
    {
        parent::applyBeforeQueryCallbacks();

        $this->restrict();
    }

    /**
     * An "exists" condition only asks its inner query for the bindings before compiling it.
     *
     * @return list<mixed>
     */
    public function getBindings(): array
    {
        $this->restrict();

        return parent::getBindings();
    }

    /** A copy, because a later change to the inner query would get around its own limits. */
    public function addWhereExistsQuery(Builder $query, $boolean = 'and', $not = false): static
    {
        return parent::addWhereExistsQuery(clone $query, $boolean, $not);
    }

    /** @param  array<string, mixed>  $values */
    public function update(array $values): int
    {
        $this->checkChange();
        $this->verify($values);

        return parent::update($values);
    }

    public function delete($id = null): int
    {
        $this->checkChange();

        return parent::delete($id);
    }

    /** @param  array<mixed>  $values */
    public function insert(array $values): bool
    {
        return parent::insert($this->claim($values));
    }

    /** @param  array<mixed>  $values */
    public function insertOrIgnore(array $values): int
    {
        return parent::insertOrIgnore($this->claim($values));
    }

    /**
     * @param  array<mixed>  $values
     * @return Collection<int, object>
     */
    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null): Collection
    {
        return parent::insertOrIgnoreReturning($this->claim($values), $returning, $uniqueBy);
    }

    public function insertGetId(array $values, $sequence = null): int
    {
        return parent::insertGetId($this->claim([$values])[0], $sequence);
    }

    /**
     * Refused, because a conflict on any unique key could update the record of another administration.
     *
     * @param  array<mixed>  $values
     * @param  array<mixed>|string  $uniqueBy
     * @param  array<mixed>|null  $update
     */
    public function upsert(array $values, array|string $uniqueBy, ?array $update = null): never
    {
        $this->refuse('upsert');
    }

    /** @param  array<mixed>  $columns */
    public function insertUsing(array $columns, $query): never
    {
        $this->refuse('insertUsing');
    }

    /** @param  array<mixed>  $columns */
    public function insertOrIgnoreUsing(array $columns, $query): never
    {
        $this->refuse('insertOrIgnoreUsing');
    }

    /** @param  array<mixed>  $values */
    public function updateFrom(array $values): never
    {
        $this->refuse('updateFrom');
    }

    public function truncate(): never
    {
        $this->refuse('truncate');
    }

    private function checkChange(): void
    {
        app(WriteAccess::class)->check();

        if ($this->isAppendOnly) {
            throw new LogicException('Rows of this table are never changed or removed.');
        }
    }

    private function refuse(string $method): never
    {
        throw new LogicException("{$method}() cannot be limited to one administration.");
    }

    /**
     * Puts all conditions between brackets and adds the administration, without judging what is already there.
     * Raw SQL that closes the bracket itself can still escape; the architecture test refuses raw SQL.
     */
    private function restrict(): void
    {
        $id = app(CurrentAdministration::class)->id();

        if (! is_string($this->from)) {
            throw new LogicException('A raw table cannot be limited to one administration.');
        }

        // Read from the table name here rather than through the grammar, because this runs several times for every statement.
        $column = preg_replace('/^.*\sas\s+/i', '', $this->from).'.'.self::COLUMN;

        if ($this->restricted === [$column, $id, $this->wheres]) {
            return;
        }

        $nested = $this->forNestedWhere();
        $nested->wheres = $this->wheres;
        $this->wheres = $this->wheres === [] ? [] : [['type' => 'Nested', 'query' => $nested, 'boolean' => 'and']];

        // Part of the SQL, so no change to the bindings can replace it.
        $this->where($column, '=', new Expression($id));
        $this->restricted = [$column, $id, $this->wheres];
    }

    /**
     * @param  array<mixed>  $values
     * @return list<array<string, mixed>>
     */
    private function claim(array $values): array
    {
        app(WriteAccess::class)->check();
        $id = app(CurrentAdministration::class)->id();

        if ($values === []) {
            return [];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = is_array(array_first($values)) ? array_values($values) : [$values];

        foreach ($rows as $index => $row) {
            if (! $this->verify($row, $id)) {
                $rows[$index] = [...$row, self::COLUMN => $id];
            }
        }

        return $rows;
    }

    /**
     * Tells whether the values name an administration, which can only be the current one.
     *
     * @param  array<string, mixed>  $values
     * @param  int|null  $id  the current administration, when the caller has it already
     */
    private function verify(array $values, ?int $id = null): bool
    {
        $isNamed = false;

        // Loops instead of callbacks, because this runs for every row that is written.
        foreach ($values as $column => $value) {
            if (strtolower(Str::afterLast((string) $column, '.')) !== self::COLUMN) {
                continue;
            }

            if (self::toId($value) !== ($id ??= app(CurrentAdministration::class)->id())) {
                throw new OtherAdministration;
            }

            $isNamed = true;
        }

        return $isNamed;
    }
}
