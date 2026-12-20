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
use Openbalans\Platform\Console\CleanSignIns;
use Openbalans\Platform\Console\Install;
use Openbalans\Platform\Console\Recover;
use Openbalans\Platform\Members\RolePermissions;
use Openbalans\Platform\Queue\JobContext;
use Openbalans\Platform\Queue\RetryInAdministration;
use Openbalans\Platform\Queue\SyncInAdministration;
use Openbalans\Platform\Runner\ActionRunner;
use Openbalans\Platform\Runner\FreshSignIn;
use Openbalans\Platform\Runner\Permissions;
use Openbalans\Platform\SignIns\RecentSignIn;
use Openbalans\Platform\SignIns\Visitor;

final class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The arguments in a stack trace include what a query looked for, such as an address or a hash (SEC-12).
        ini_set('zend.exception_ignore_args', '1');

        $this->app->scoped(CurrentAdministration::class);
        $this->app->scoped(Trace::class);
        $this->app->scoped(WriteAccess::class);
        $this->app->scoped(JobContext::class);
        $this->app->scoped(Visitor::class);
        $this->app->scoped(Runner::class, ActionRunner::class);
        $this->app->bind(Permissions::class, RolePermissions::class);
        $this->app->bind(FreshSignIn::class, RecentSignIn::class);
        $this->app->extend(RetryCommand::class, fn (): RetryCommand => new RetryInAdministration);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/health.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/sign-in.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'platform');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'platform');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->commands([AssignOwner::class, CleanSecurityLog::class, CleanSignIns::class, Install::class, Recover::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(CleanSecurityLog::class)->daily();
            $schedule->command(CleanSignIns::class)->daily();
        });

        // Resolved per job, because scoped instances are replaced between requests and jobs.
        Queue::extend('sync', fn (): SyncInAdministration => new SyncInAdministration);
        Queue::createPayloadUsing(fn (): array => app(JobContext::class)->payload());
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => app(JobContext::class)->enter($event->job));
        Event::listen(JobAttempted::class, fn (JobAttempted $event) => app(JobContext::class)->leave($event->job));
    }
}
