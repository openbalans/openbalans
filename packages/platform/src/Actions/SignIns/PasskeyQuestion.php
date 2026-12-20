<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Output;

final readonly class PasskeyQuestion implements Output
{
    /** @param  string  $options  JSON for navigator.credentials: PublicKeyCredentialRequestOptions for get(), or PublicKeyCredentialCreationOptions for create() */
    public function __construct(public string $options) {}
}
