<?php

declare(strict_types=1);

namespace Tests\Support\Administrations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Openbalans\Platform\Administrations\BelongsToAdministration;

/**
 * @property int $id
 * @property int $administration_id
 * @property int|null $parent_id
 * @property string $body
 * @property int $views
 */
final class Note extends Model
{
    use BelongsToAdministration;
    use SoftDeletes;

    protected $guarded = [];

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return BelongsToMany<self, $this, NoteLink> */
    public function links(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'note_links', 'note_id', 'linked_id')->using(NoteLink::class);
    }
}
