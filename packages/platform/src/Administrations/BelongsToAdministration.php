<?php

declare(strict_types=1);

namespace Openbalans\Platform\Administrations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * For every model with administration data (DATA-1).
 *
 * @phpstan-require-extends Model
 */
trait BelongsToAdministration
{
    protected static function bootBelongsToAdministration(): void
    {
        static::addGlobalScope('administration', function (Builder $query): void {
            $query->where($query->qualifyColumn('administration_id'), app(CurrentAdministration::class)->id());
        });
    }

    protected function initializeBelongsToAdministration(): void
    {
        $this->mergeCasts(['administration_id' => 'integer']);
    }

    /** Every query of the model starts here, also without scopes or events. */
    protected function newBaseQueryBuilder(): AdministrationQuery
    {
        return new AdministrationQuery($this->getConnection(), isAppendOnly: $this->isAppendOnly());
    }

    /** A model that returns true refuses every update and delete. */
    protected function isAppendOnly(): bool
    {
        return false;
    }

    /** @return array<mixed> */
    protected function getAttributesForInsert(): array
    {
        if ($this->getAttributeFromArray('administration_id') === null) {
            $this->setAttribute('administration_id', app(CurrentAdministration::class)->id());
        }

        return parent::getAttributesForInsert();
    }

    /**
     * The query would not find the record of another administration, so saving it would fail silently.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        $original = $this->getRawOriginal('administration_id');

        if ($original !== null && AdministrationQuery::toId($original) !== app(CurrentAdministration::class)->id()) {
            throw new OtherAdministration;
        }

        parent::setKeysForSaveQuery($query);

        return $query;
    }
}
