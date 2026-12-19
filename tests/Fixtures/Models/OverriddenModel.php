<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class OverriddenModel extends Model
{
    use HasOwner;

    protected static function bootHasOwner(): void
    {
        self::addGlobalScope('active', fn (Builder $query): Builder => $query->where('active', true));
    }
}
