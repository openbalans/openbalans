<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use Openbalans\Platform\SignIns\PasswordPolicy;
use SensitiveParameter;

/** With one complete new method, and an old secret or the choice to go without one. */
final readonly class RecoverInput implements Input
{
    /**
     * @param  string|null  $password  the new one, with appSecret and code
     * @param  string|null  $appSecret  the sealed copy of users.start_recovery_app
     * @param  string|null  $passkey  JSON of the PublicKeyCredential that the browser made
     * @param  string|null  $proof  the old password or a recovery code. Laravel trims a field with this name
     * @param  bool  $withoutProof  suspends every membership
     */
    public function __construct(
        #[Secret(100)] #[SensitiveParameter] public string $token,
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public ?string $password = null,
        #[Secret(1000)] #[SensitiveParameter] public ?string $appSecret = null,
        #[Secret(50)] #[SensitiveParameter] public ?string $code = null,
        #[Secret(10_000)] #[SensitiveParameter] public ?string $passkey = null,
        public ?ProofKind $proofKind = null,
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public ?string $proof = null,
        public bool $withoutProof = false,
    ) {}
}
