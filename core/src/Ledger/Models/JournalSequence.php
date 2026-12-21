<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\BelongsToAdministration;

/**
 * The last number of a journal in a fiscal year (LED-7).
 *
 * @property int $id
 * @property int $administration_id
 * @property int $last_number
 */
final class JournalSequence extends Model
{
    use BelongsToAdministration;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['last_number' => 'integer'];
    }
}
