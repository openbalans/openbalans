<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class ExtensionInput implements Input
{
    /** @param  string  $package  the Composer name, such as "acme/bank" */
    public function __construct(#[Text(100)] public string $package) {}
}
