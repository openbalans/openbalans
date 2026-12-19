<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

final class ScopedModel extends Model
{
    use HasOwner;
}
