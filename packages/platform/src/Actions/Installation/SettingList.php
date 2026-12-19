<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Installation;

use Openbalans\Contracts\Actions\Output;

final readonly class SettingList implements Output
{
    /** @param  list<SettingOutput>  $settings */
    public function __construct(public array $settings) {}
}
