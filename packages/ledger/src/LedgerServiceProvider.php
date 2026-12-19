<?php

declare(strict_types=1);

namespace Openbalans\Ledger;

use Illuminate\Support\ServiceProvider;
use Openbalans\Ledger\Console\CheckTriggers;

final class LedgerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'ledger');
        $this->commands([CheckTriggers::class]);
    }
}
