<?php

declare(strict_types=1);

namespace Openbalans\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Openbalans\Platform\Administrations\UsesSingleTable;
use Openbalans\Platform\SignIns\ChallengePurpose;

/**
 * A random value that a passkey has to sign, once and within a few minutes. Use PasskeyChallenges.
 *
 * @property int $id
 * @property string $challenge_hash
 * @property ChallengePurpose $purpose
 * @property string|null $made_for see SetupFor; null for signing in
 * @property string|null $webauthn_handle of the person who registers
 * @property CarbonImmutable $expires_at
 */
final class PasskeyChallenge extends Model
{
    use UsesSingleTable;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['purpose' => ChallengePurpose::class, 'expires_at' => 'immutable_datetime'];
    }
}
