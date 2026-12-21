<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use Openbalans\Core\Contracts\Actions\Text;
use SensitiveParameter;

final readonly class AddPasskeyInput implements Input
{
    /** @param  string  $passkey  JSON of the PublicKeyCredential that the browser made */
    public function __construct(
        #[Text(100)] public string $name,
        #[Secret(10_000)] #[SensitiveParameter] public string $passkey,
    ) {}
}
