<?php

declare(strict_types=1);

namespace Openbalans\Platform\Administrations;

use Illuminate\Database\Eloquent\Model;

/**
 * For every model without administration data, which is exempt from BelongsToAdministration by name.
 *
 * @phpstan-require-extends Model
 */
trait UsesSingleTable
{
    protected function newBaseQueryBuilder(): SingleTableQuery
    {
        // A new model, because setTable() may have changed this one.
        return new SingleTableQuery($this->getConnection(), new self()->getTable(), $this->isAppendOnly());
    }

    /** A model that returns true refuses every update and delete. */
    protected function isAppendOnly(): bool
    {
        return false;
    }
}
