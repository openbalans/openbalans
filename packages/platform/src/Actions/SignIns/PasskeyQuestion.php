<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Output;

final readonly class PasskeyQuestion implements Output
{
    /** @param  string  $options  JSON with PublicKeyCredentialRequestOptions, for navigator.credentials.get() */
    public function __construct(public string $options) {}
}
