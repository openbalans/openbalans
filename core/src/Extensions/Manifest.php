<?php

declare(strict_types=1);

namespace Openbalans\Core\Extensions;

use Composer\Autoload\ClassLoader;
use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Contracts\Extensions\Declaration;

/**
 * Finds the installed packages of the Composer type "openbalans-extension". From installed.php, which Composer writes on
 * every change and PHP keeps compiled, so no cache of our own is needed. Remembered for the process: packages only
 * change with a deploy, which starts new processes.
 */
final class Manifest
{
    public const string TYPE = 'openbalans-extension';

    /** @var array<string, Installed>|null */
    private ?array $packages = null;

    /** @param  string  $installed  the path of vendor/composer/installed.php */
    public function __construct(private readonly string $installed) {}

    /** @return array<string, Installed> by package name, in order */
    public function packages(): array
    {
        return $this->packages ??= $this->read();
    }

    /** @return array<string, Installed> */
    private function read(): array
    {
        $installed = is_file($this->installed) ? require $this->installed : null;
        $versions = is_array($installed) && is_array($installed['versions'] ?? null) ? $installed['versions'] : [];
        $packages = [];

        foreach ($versions as $package => $values) {
            $extension = is_string($package) && is_array($values) && ($values['type'] ?? null) === self::TYPE ? $this->extension($package, $values) : null;

            if ($extension instanceof Installed) {
                $packages[$package] = $extension;
            }
        }

        ksort($packages);

        return $packages;
    }

    /**
     * Null when it cannot be offered: no valid name, path, composer.json or declaration.
     *
     * @param  array<mixed>  $values
     */
    private function extension(string $package, array $values): ?Installed
    {
        $path = realpath(is_string($values['install_path'] ?? null) ? $values['install_path'] : '');
        $composer = $path !== false && is_file($path.'/composer.json') ? json_decode((string) file_get_contents($path.'/composer.json'), true) : null;
        $composer = is_array($composer) ? $composer : [];
        $autoload = is_array($composer['autoload'] ?? null) ? $composer['autoload'] : [];
        $class = is_array($autoload['psr-4'] ?? null) ? array_key_first($autoload['psr-4']).'Extension' : '';

        if (! Installed::isPackage($package) || $path === false || ! class_exists($class) || ! is_subclass_of($class, Declaration::class)) {
            return null;
        }

        // Otherwise one package could speak for another, whose class it names.
        if (! str_starts_with($this->fileOf($class), $path.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $declaration = new $class;
        $version = $values['pretty_version'] ?? null;
        $isValid = $this->isText($declaration->name(), 100) && $this->isText($declaration->description(), 500)
            && $this->isCapabilities($declaration->capabilities()) && is_string($version) && $this->isLine($version, 100);

        return $isValid ? new Installed($package, $version, $this->author($composer), $path, $declaration) : null;
    }

    /** Where Composer loads it from; empty when no loader knows it. */
    private function fileOf(string $class): string
    {
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $file = $loader->findFile($class);

            if (is_string($file)) {
                return (string) realpath($file);
            }
        }

        return '';
    }

    /** Checked, because nothing checks the types in the code of an extension. */
    private function isCapabilities(mixed $capabilities): bool
    {
        $seen = [];

        foreach (is_array($capabilities) && array_is_list($capabilities) ? $capabilities : [null] as $capability) {
            if (! $capability instanceof Capability || isset($seen[$capability->value])) {
                return false;
            }

            $seen[$capability->value] = true;
        }

        return true;
    }

    private function isText(mixed $texts, int $max): bool
    {
        return is_array($texts) && array_all(['nl', 'en'], fn (string $locale): bool => $this->isLine($texts[$locale] ?? null, $max));
    }

    private function isLine(mixed $text, int $max): bool
    {
        return is_string($text) && trim($text) !== '' && mb_strlen($text) <= $max && preg_match('/[\p{Cc}\p{Cf}]/u', $text) !== 1;
    }

    /** @param  array<mixed>  $composer */
    private function author(array $composer): ?string
    {
        $authors = is_array($composer['authors'] ?? null) ? $composer['authors'] : [];
        $author = is_array($authors[0] ?? null) ? $authors[0]['name'] ?? null : null;

        return is_string($author) && $this->isLine($author, 100) ? trim($author) : null;
    }
}
