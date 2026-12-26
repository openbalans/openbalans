<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Actions\Administrations\AdministrationOutput;
use Openbalans\Core\Contracts\Actions\Output;

final readonly class ExtensionDetails implements Output
{
    /**
     * @param  string  $vendor  of the package, which Packagist checks
     * @param  string|null  $author  the first author in its composer.json, which anybody can write there
     * @param  list<string>  $may  codes of the capabilities that turning it on grants now
     * @param  list<string>  $mayNot  codes of the other capabilities, then those of what no extension does
     * @param  list<string>  $newSinceApproval  codes in $may that were not approved when it was turned on
     * @param  list<AdministrationOutput>  $administrations  where it is on, when it is not on for all
     */
    public function __construct(
        public string $package,
        public string $name,
        public string $description,
        public string $version,
        public string $vendor,
        public ?string $author,
        public bool $isFromOpenbalans,
        public bool $isInstalled,
        public bool $isEnabled,
        public array $may,
        public array $mayNot,
        public array $newSinceApproval,
        public bool $allAdministrations,
        public array $administrations,
    ) {}
}
