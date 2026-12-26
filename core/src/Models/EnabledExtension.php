<?php

declare(strict_types=1);

namespace Openbalans\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\UsesSingleTable;

/**
 * An extension that an administrator turned on, for the whole installation. Read for every action of the extension,
 * never from a cache, so turning it off applies at once in every process (DATA-2).
 *
 * @property int $id
 * @property string $package
 * @property string $version as it was when it was turned on
 * @property string $capabilities that were approved, as codes separated by commas
 * @property bool $all_administrations also those that come later
 * @property int|null $enabled_by null when the system turned it on
 */
final class EnabledExtension extends Model
{
    use UsesSingleTable;

    protected $table = 'extensions';

    protected $fillable = ['package', 'version', 'capabilities', 'all_administrations', 'enabled_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['all_administrations' => 'boolean', 'enabled_by' => 'integer'];
    }
}
