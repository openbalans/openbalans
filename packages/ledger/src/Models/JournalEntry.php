<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Openbalans\Platform\Administrations\BelongsToAdministration;

final class JournalEntry extends Model
{
    use BelongsToAdministration;

    protected $guarded = [];
}
