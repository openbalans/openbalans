<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\BelongsToAdministration;

/**
 * Which code of RGS an account refers to, once per version.
 *
 * @property int $id
 * @property int $administration_id
 * @property string $rgs_version
 * @property string $rgs_code
 */
final class AccountRgsMapping extends Model
{
    use BelongsToAdministration;

    public $timestamps = false;

    protected $guarded = [];
}
