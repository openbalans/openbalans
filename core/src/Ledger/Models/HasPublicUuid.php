<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A uuid for the outside; the key stays a number. Not HasUuids, whose uniqueIds() Eloquent asks again for every attribute,
 * which makes coverage with branches slow: Xdebug remembers each call until the process ends.
 *
 * @phpstan-require-extends Model
 */
trait HasPublicUuid
{
    protected static function bootHasPublicUuid(): void
    {
        static::creating(function (Model $model): void {
            $model->setAttribute('uuid', $model->getAttribute('uuid') ?: Str::uuid7()->toString());
        });
    }
}
