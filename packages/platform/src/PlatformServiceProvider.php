<?php

declare(strict_types=1);

namespace Openbalans\Platform;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Console\RetryCommand;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\WriteAccess;
use Openbalans\Platform\Console\AssignOwner;
use Openbalans\Platform\Console\CleanSecurityLog;
use Openbalans\Platform\Console\Install;
use Openbalans\Platform\Members\RolePermissions;
use Openbalans\Platform\Queue\JobContext;
use Openbalans\Platform\Queue\RetryInAdministration;
use Openbalans\Platform\Queue\SyncInAdministration;
use Openbalans\Platform\Runner\ActionRunner;
use Openbalans\Platform\Runner\FreshSignIn;
use Openbalans\Platform\Runner\NoFreshSignIn;
use Openbalans\Platform\Runner\Permissions;

final class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentAdministration::class);
        $this->app->scoped(Trace::class);
        $this->app->scoped(WriteAccess::class);
        $this->app->scoped(JobContext::class);
        $this->app->scoped(Runner::class, ActionRunner::class);
        $this->app->bind(Permissions::class, RolePermissions::class);
        $this->app->bind(FreshSignIn::class, NoFreshSignIn::class);
        $this->app->extend(RetryCommand::class, fn (): RetryCommand => new RetryInAdministration);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/health.php');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->commands([AssignOwner::class, CleanSecurityLog::class, Install::class]);
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command(CleanSecurityLog::class)->daily());

        // Resolved per job, because scoped instances are replaced between requests and jobs.
        Queue::extend('sync', fn (): SyncInAdministration => new SyncInAdministration);
        Queue::createPayloadUsing(fn (): array => app(JobContext::class)->payload());
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => app(JobContext::class)->enter($event->job));
        Event::listen(JobAttempted::class, fn (JobAttempted $event) => app(JobContext::class)->leave($event->job));
    }
}
