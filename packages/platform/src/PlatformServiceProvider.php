<?php

declare(strict_types=1);

namespace Openbalans\Platform;

use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/health.php');
    }
}
