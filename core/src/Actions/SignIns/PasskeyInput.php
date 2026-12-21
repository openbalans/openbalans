<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Secret;
use SensitiveParameter;

final readonly class PasskeyInput implements Input
{
    /** @param  string  $answer  JSON of the PublicKeyCredential of the browser */
    public function __construct(#[Secret(10_000)] #[SensitiveParameter] public string $answer) {}
}
