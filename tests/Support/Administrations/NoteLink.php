<?php

declare(strict_types=1);

namespace Tests\Support\Administrations;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Openbalans\Platform\Administrations\BelongsToAdministration;

final class NoteLink extends Pivot
{
    use BelongsToAdministration;

    protected $table = 'note_links';
}
