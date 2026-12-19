<?php

declare(strict_types=1);

namespace Openbalans\Platform\Administrations;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use LogicException;

/**
 * For a model without administration data: from() and setTable() cannot point it at another table.
 * Joins, unions and subqueries are not covered; the architecture test refuses raw ones.
 */
final class SingleTableQuery extends Builder
{
    public function __construct(ConnectionInterface $connection, private readonly string $table, private readonly bool $isAppendOnly = false)
    {
        parent::__construct($connection);
    }

    public function from($table, $as = null): static
    {
        if ($table !== $this->table) {
            throw new LogicException("This query is limited to the table {$this->table}.");
        }

        return parent::from($table, $as);
    }

    public function fromSub($query, $as): never
    {
        throw new LogicException("This query is limited to the table {$this->table}.");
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

        return parent::update($values);
    }

    /** @param  array<string, mixed>  $values */
    public function updateFrom(array $values): int
    {
        $this->checkChange();

        return parent::updateFrom($values);
    }

    /**
     * @param  array<mixed>  $values
     * @param  non-empty-string|non-empty-array<int, non-empty-string>  $uniqueBy
     * @param  array<mixed>|null  $update
     */
    public function upsert(array $values, array|string $uniqueBy, ?array $update = null): int
    {
        $this->checkChange();

        return parent::upsert($values, $uniqueBy, $update);
    }

    public function delete($id = null): int
    {
        $this->checkChange();

        return parent::delete($id);
    }

    public function truncate(): void
    {
        $this->checkChange();

        parent::truncate();
    }

    private function checkChange(): void
    {
        if ($this->isAppendOnly) {
            throw new LogicException('Rows of this table are never changed or removed.');
        }
    }

    public function newQuery(): Builder
    {
        return new Builder($this->connection, $this->grammar, $this->processor);
    }
}
