<?php

declare(strict_types=1);

namespace Openbalans\Ui;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

final class UiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'ui');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'ui');

        if ($this->app->environment('local', 'testing')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/trial.php');
        }
    }
}
