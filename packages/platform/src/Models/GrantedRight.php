<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Platform\Administrations\UsesSingleTable;

/**
 * @property int $id
 * @property int $user_id
 * @property InstallationRight $right
 * @property int|null $granted_by
 */
final class GrantedRight extends Model
{
    use UsesSingleTable;

    protected $table = 'installation_rights';

    protected $fillable = ['user_id', 'right', 'granted_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'right' => InstallationRight::class, 'granted_by' => 'integer'];
    }
}
