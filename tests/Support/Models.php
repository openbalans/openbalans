<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Eloquent\Model;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

final class Models
{
    /**
     * @param  list<string>  $directories
     * @return list<class-string<Model>>
     */
    public static function in(array $directories): array
    {
        $files = [];

        // Loading every file also finds a model that shares a file with another class.
        foreach (Finder::create()->files()->name('*.php')->in($directories) as $file) {
            require_once $files[] = (string) $file->getRealPath();
        }

        return array_values(array_filter(
            get_declared_classes(),
            fn (string $class): bool => is_subclass_of($class, Model::class)
                && in_array(new ReflectionClass($class)->getFileName(), $files, true),
        ));
    }

    /**
     * @param  list<class-string<Model>>  $models
     * @return list<class-string<Model>>
     */
    public static function misplaced(array $models): array
    {
        return array_values(array_filter(
            $models,
            fn (string $model): bool => preg_match('/^\w+\\\\\w+\\\\(Ledger\\\\)?Models\\\\/', $model) !== 1,
        ));
    }

    /**
     * Reports by default: a model without administration data must be exempted by name.
     *
     * @param  list<class-string<Model>>  $models
     * @param  list<class-string<Model>>  $exempt
     * @return list<class-string<Model>>
     */
    public static function withoutScope(string $scope, array $models, array $exempt = []): array
    {
        return array_values(array_filter(
            array_diff($models, $exempt),
            // An abstract model cannot boot; the models that extend it are checked instead.
            fn (string $model): bool => ! new ReflectionClass($model)->isAbstract() && ! (new $model)->hasGlobalScope($scope),
        ));
    }

    /**
     * @param  class-string  $trait
     * @param  list<class-string<Model>>  $models
     * @param  list<class-string<Model>>  $exempt
     * @return list<class-string<Model>>
     */
    public static function withoutTrait(string $trait, array $models, array $exempt = []): array
    {
        return array_values(array_filter(
            array_diff($models, $exempt),
            fn (string $model): bool => ! in_array($trait, class_uses_recursive($model), true),
        ));
    }
}
