<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\ListOf;
use Openbalans\Core\Contracts\Actions\Text;

final readonly class EnableExtensionInput implements Input
{
    /**
     * @param  bool  $allAdministrations  also those that come later; otherwise those in the list
     * @param  list<AdministrationChoice>  $administrations
     * @param  bool  $trustsMaker  the administrator said so, for an extension that is not from Openbalans
     * @param  list<CapabilityChoice>  $capabilities  what the administrator saw it would get, which has to be what it gets
     */
    public function __construct(
        #[Text(100)] public string $package,
        public bool $allAdministrations = false,
        #[ListOf(AdministrationChoice::class, 1000)] public array $administrations = [],
        public bool $trustsMaker = false,
        #[ListOf(CapabilityChoice::class, 10)] public array $capabilities = [],
    ) {}
}
