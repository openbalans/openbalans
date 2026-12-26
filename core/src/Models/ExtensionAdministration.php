<?php

declare(strict_types=1);

namespace Openbalans\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\UsesSingleTable;

/**
 * An administration that an extension was turned on for, when it is not on for all. Chosen by an administrator of the
 * installation, so it belongs to the installation and not to the administration.
 *
 * @property int $id
 * @property int $extension_id
 * @property int $administration_id
 */
final class ExtensionAdministration extends Model
{
    use UsesSingleTable;

    public $timestamps = false;

    protected $fillable = ['extension_id', 'administration_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['extension_id' => 'integer', 'administration_id' => 'integer'];
    }
}
