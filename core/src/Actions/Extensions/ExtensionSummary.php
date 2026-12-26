<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class ExtensionSummary implements Output
{
    /**
     * @param  string  $name  the package, when it is no longer installed
     * @param  string  $vendor  of the package, which Packagist checks
     * @param  string|null  $author  the first author in its composer.json, which anybody can write there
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
    ) {}
}
