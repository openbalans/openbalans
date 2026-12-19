<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Builder;

trait HasOwner
{
    protected static function bootHasOwner(): void
    {
        static::addGlobalScope('owner', fn (Builder $query): Builder => $query->where('owner_id', 1));
    }
}
