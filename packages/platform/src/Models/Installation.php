<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * The one row that stands for this installation. Whoever locks it is the only one who changes installation rights
 * or uses what they give. Always the first lock, before an administration.
 *
 * @property int $id
 */
final class Installation extends Model
{
    use UsesSingleTable;

    protected $table = 'installation';

    public static function lock(): void
    {
        self::query()->lockForUpdate()->first() ?? throw new LogicException('The table installation has lost its only row. Run openbalans:install to see how to add it.');
    }
}
