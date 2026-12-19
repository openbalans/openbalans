<?php

declare(strict_types=1);

namespace Openbalans\Ui;

use Illuminate\Support\ServiceProvider;

final class UiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->environment('local', 'testing')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/trial.php');
        }
    }
}
