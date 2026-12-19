<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * @property int $id
 * @property string $name
 * @property string $base_currency
 */
final class Administration extends Model
{
    use UsesSingleTable;

    protected $fillable = ['name', 'base_currency'];

    protected $attributes = ['base_currency' => 'EUR'];
}
