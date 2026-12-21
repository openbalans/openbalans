<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Installation;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class SettingOutput implements Output
{
    /** @param  string|null  $value  always null for a secret */
    public function __construct(public string $name, public ?string $value, public bool $isSecret, public bool $isSet) {}
}
