<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Invitations;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Platform\SignIns\PasswordPolicy;
use SensitiveParameter;

/** With one complete method: a password, app secret and code, or a passkey. */
final readonly class AcceptAsNewInput implements Input
{
    /**
     * @param  string|null  $password  Laravel trims fields with another name, such as new_password
     * @param  string|null  $appSecret  the sealed copy of invitations.start_app
     * @param  string|null  $passkey  JSON of the PublicKeyCredential that the browser made
     */
    public function __construct(
        #[Secret(100)] #[SensitiveParameter] public string $token,
        #[Text(255)] public string $name,
        #[Text(254)] #[SensitiveParameter] public string $email,
        #[Secret(PasswordPolicy::MAX)] #[SensitiveParameter] public ?string $password = null,
        #[Secret(1000)] #[SensitiveParameter] public ?string $appSecret = null,
        #[Secret(50)] #[SensitiveParameter] public ?string $code = null,
        #[Secret(10_000)] #[SensitiveParameter] public ?string $passkey = null,
    ) {}
}
