<?php

declare(strict_types=1);

namespace Openbalans\Core\Extensions;

use Openbalans\Core\Contracts\Extensions\Declaration;

/** An extension that Composer installed, with a valid declaration. Installed is not on. */
final readonly class Installed
{
    /** Composer's rule for a package name, which cannot have "--" in its vendor. At most 99, so id() fits the log. */
    private const string PACKAGE = '~^(?=.{3,99}$)[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$~D';

    /** @param  string|null  $author  the first author in its composer.json, which anybody can write there */
    public function __construct(
        public string $package,
        public string $version,
        public ?string $author,
        public string $path,
        public Declaration $declaration,
    ) {}

    public static function isPackage(string $package): bool
    {
        return preg_match(self::PACKAGE, $package) === 1;
    }

    /**
     * Only a vendor name, which Packagist keeps for its owner. A repository of another kind can use any vendor, so this
     * is no proof of who made it.
     */
    public function isFromOpenbalans(): bool
    {
        return self::isOpenbalans($this->package);
    }

    public static function isOpenbalans(string $package): bool
    {
        return self::vendorOf($package) === 'openbalans';
    }

    /** For the namespace of its views and translations, and as the subject in the log, which has no room for a slash. */
    public function id(): string
    {
        return self::idOf($this->package);
    }

    public static function idOf(string $package): string
    {
        return str_replace('/', '--', $package);
    }

    public static function vendorOf(string $package): string
    {
        return explode('/', $package)[0];
    }

    /** The vendor, which Packagist checks, next to the author, which it does not. */
    public function maker(): string
    {
        $vendor = self::vendorOf($this->package);

        return $this->author === null ? $vendor : "{$vendor} (author: {$this->author})";
    }

    public function name(string $locale): string
    {
        $names = $this->declaration->name();

        return $names[$locale] ?? $names['nl'];
    }

    public function description(string $locale): string
    {
        $descriptions = $this->declaration->description();

        return $descriptions[$locale] ?? $descriptions['nl'];
    }
}
