<?php

declare(strict_types=1);

namespace Openbalans\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Core\Administrations\UsesSingleTable;

/**
 * A public OAuth client that registered itself, for the whole installation (ADR-0021). Use OAuthClients.
 *
 * @property int $id
 * @property string $client_id
 * @property string $name what the client claims to be, cleaned; possibly empty
 * @property list<string> $redirect_uris
 * @property CarbonImmutable $created_at
 */
final class OAuthClient extends Model
{
    use UsesSingleTable;

    protected $table = 'oauth_clients';

    protected $fillable = ['client_id', 'name', 'redirect_uris'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['redirect_uris' => 'array', 'created_at' => 'immutable_datetime'];
    }
}
