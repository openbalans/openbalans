<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Secret;
use SensitiveParameter;

final readonly class PasskeyInput implements Input
{
    /** @param  string  $answer  JSON of the PublicKeyCredential of the browser */
    public function __construct(#[Secret(10_000)] #[SensitiveParameter] public string $answer) {}
}
