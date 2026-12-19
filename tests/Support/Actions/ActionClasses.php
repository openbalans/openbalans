<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Composer\Autoload\ClassLoader;
use Openbalans\Contracts\Actions\Action;
use PhpToken;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

final class ActionClasses
{
    /** @return list<string> every directory that can hold actions */
    public static function directories(string $root): array
    {
        return array_values(array_filter([...(array) glob($root.'/packages/*/src'), ...(array) glob($root.'/extensions/*/src'), $root.'/app'], is_dir(...)));
    }

    /**
     * @param  class-string  $interface
     * @param  list<string>  $directories
     * @return list<class-string>
     */
    public static function in(array $directories, string $interface = Action::class): array
    {
        $files = [];
        $loader = new ClassLoader;

        // The core does not autoload extensions.
        foreach (preg_grep('~/extensions/~', $directories) as $directory) {
            $composer = json_decode((string) file_get_contents(dirname($directory).'/composer.json'), true);
            $loader->addPsr4(array_key_first($composer['autoload']['psr-4']), $directory);
        }

        $loader->register();

        foreach (Finder::create()->files()->name('*.php')->in($directories)->notPath('~(^|/)(vendor|migrations|routes)/~') as $file) {
            require_once $files[] = (string) $file->getRealPath();
        }

        $loader->unregister();

        return array_values(array_filter(
            get_declared_classes(),
            fn (string $class): bool => is_subclass_of($class, $interface)
                && in_array(new ReflectionClass($class)->getFileName(), $files, true),
        ));
    }

    /**
     * The actions that SameEverywhere::prove() is called with, at least once with an output as the expected result.
     *
     * @return list<string>
     */
    public static function provenIn(string $code): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($code), fn (PhpToken $token): bool => ! $token->isIgnorable()));
        $text = implode(' ', array_map(fn (PhpToken $token): string => $token->text, $tokens));
        preg_match_all('/\buse ([\w\\\\]+)(?: as (\w+))? ;/', $text, $imports, PREG_SET_ORDER);
        // The second group is the text between balanced brackets.
        preg_match_all('/\bSameEverywhere :: prove (\(((?:[^()]++|(?1))*)\))/', $text, $calls);
        $names = [];

        foreach ($imports as $import) {
            $names[$import[2] ?? class_basename($import[1])] = $import[1];
        }

        $proven = [];

        foreach ($calls[2] as $arguments) {
            if (preg_match('/^ (?:action : )?\\\\?([\w\\\\]+) :: class/', $arguments, $action) === 1 && preg_match('/\bRefused\b/', $arguments) !== 1) {
                $proven[] = $names[$action[1]] ?? $action[1];
            }
        }

        return array_values(array_unique($proven));
    }
}
