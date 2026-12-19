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
    public function __construct(ConnectionInterface $connection, private readonly string $table)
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

    public function newQuery(): Builder
    {
        return new Builder($this->connection, $this->grammar, $this->processor);
    }
}
