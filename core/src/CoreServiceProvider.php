<?php

declare(strict_types=1);

namespace Openbalans\Core;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Config\Repository;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Queue\Console\RetryCommand;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;
use Openbalans\Core\Actions\Agents\ListAgentAdministrations;
use Openbalans\Core\Administrations\AcrossAdministrations;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Administrations\RowSecurity;
use Openbalans\Core\Administrations\WriteAccess;
use Openbalans\Core\Agents\AgentEntrance;
use Openbalans\Core\Agents\AgentTools;
use Openbalans\Core\Console\AssignOwner;
use Openbalans\Core\Console\CleanAgentGrants;
use Openbalans\Core\Console\CleanSecurityLog;
use Openbalans\Core\Console\CleanSignIns;
use Openbalans\Core\Console\ConnectAgent;
use Openbalans\Core\Console\DisableExtension;
use Openbalans\Core\Console\DisconnectAgent;
use Openbalans\Core\Console\EnableExtension;
use Openbalans\Core\Console\Install;
use Openbalans\Core\Console\ListExtensions;
use Openbalans\Core\Console\Recover;
use Openbalans\Core\Contracts\Actions\OutcomeUnknown;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Contracts\Agents\AgentGate;
use Openbalans\Core\Extensions\ExtensionServiceProvider;
use Openbalans\Core\Extensions\Manifest;
use Openbalans\Core\Http\Middleware\IdentifyClient;
use Openbalans\Core\Http\Middleware\IdentifyVisitor;
use Openbalans\Core\Http\Middleware\RequireCsrfToken;
use Openbalans\Core\Http\Middleware\RequireHttps;
use Openbalans\Core\Http\Middleware\SecurityHeaders;
use Openbalans\Core\Ledger\Console\CheckTriggers;
use Openbalans\Core\Ledger\LedgerTools;
use Openbalans\Core\Members\RolePermissions;
use Openbalans\Core\Queue\JobContext;
use Openbalans\Core\Queue\RetryInAdministration;
use Openbalans\Core\Queue\SyncInAdministration;
use Openbalans\Core\Runner\ActionRunner;
use Openbalans\Core\Runner\FreshSignIn;
use Openbalans\Core\Runner\Permissions;
use Openbalans\Core\SignIns\PasskeyCheck;
use Openbalans\Core\SignIns\RecentSignIn;
use Openbalans\Core\SignIns\Visitor;

/** Sets up everything the core needs, so the application around it can be an ordinary Laravel installation (ADR-0015). */
final class CoreServiceProvider extends ServiceProvider
{
    private const string ROOT = __DIR__.'/..';

    /** The middleware group of routes without session or CSRF token. */
    public const string STATELESS = 'openbalans-stateless';

    public function register(): void
    {
        // The arguments in a stack trace include what a query looked for, such as an address or a hash (SEC-12).
        ini_set('zend.exception_ignore_args', '1');

        $this->mergeConfigFrom(self::ROOT.'/config/openbalans.php', 'openbalans');
        $config = $this->app->make(Repository::class);
        $settings = new RequiredSettings($config);
        // Now, because Laravel reads some while it starts, and again after every provider had its say.
        $settings->apply();
        $this->app->booted($settings->apply(...));
        PasskeyCheck::closeOwnRoutes();

        // Laravel looks for error pages in the view paths. Those of the application come first.
        // Without those that do not exist, because view:cache stops there.
        $config->set('view.paths', array_values(array_filter([...$config->array('view.paths'), self::ROOT.'/resources/pages'], fn (mixed $path): bool => is_string($path) && is_dir($path))));
        $this->app->extend('translation.loader', $this->withFrameworkTexts(...));

        $this->app->bind('db.connector.sqlsrv', SqlServerConnector::class);
        $this->app->scoped(CurrentAdministration::class);
        $this->app->scoped(AcrossAdministrations::class);
        $this->app->singleton(RowSecurity::class);
        $this->app->scoped(Trace::class);
        $this->app->scoped(WriteAccess::class);
        $this->app->scoped(JobContext::class);
        $this->app->scoped(Visitor::class);
        $this->app->scoped(Runner::class, ActionRunner::class);
        $this->app->bind(Permissions::class, RolePermissions::class);
        $this->app->bind(FreshSignIn::class, RecentSignIn::class);
        $this->app->bind(AgentGate::class, AgentEntrance::class);
        $this->app->bind(AgentTools::class, fn (): AgentTools => new AgentTools([...LedgerTools::ACTIONS, ListAgentAdministrations::class]));
        $this->app->singleton(Manifest::class, fn (): Manifest => new Manifest($this->app->basePath('vendor/composer/installed.php')));
        $this->app->register(ExtensionServiceProvider::class);
        $this->app->extend(RetryCommand::class, fn (): RetryCommand => new RetryInAdministration);

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if (! $handler instanceof Handler) {
                return;
            }

            // The work may have been done, so a job must not do it again (QUE-1).
            $handler->dontRetry(OutcomeUnknown::class);
            $handler->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('api/*') || $request->expectsJson());
        });
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());
        $this->app->make(RowSecurity::class)->listen();

        $this->protectRequests();
        $this->loadResources();
        $this->keepAdministrationInJobs();

        $this->commands([
            AssignOwner::class, CheckTriggers::class, CleanAgentGrants::class, CleanSecurityLog::class, CleanSignIns::class, ConnectAgent::class, DisableExtension::class,
            DisconnectAgent::class, EnableExtension::class, Install::class, ListExtensions::class, Recover::class,
        ]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(CleanSecurityLog::class)->daily();
            $schedule->command(CleanSignIns::class)->daily();
            $schedule->command(CleanAgentGrants::class)->daily();
        });
    }

    private function protectRequests(): void
    {
        // Laravel fills in the middleware when it makes the kernel, so this has to come after that.
        $kernel = $this->app->make(HttpKernel::class);

        // First, so error pages from every later step get the headers too.
        $kernel->prependMiddleware(SecurityHeaders::class);
        // Not the host name, which links and redirects use. Which proxies: TRUSTED_PROXIES.
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);

        /** @var array<string, list<string>> $groups */
        // From the router, because other packages add theirs there, and the kernel would overwrite those.
        $groups = $this->app->make(Router::class)->getMiddlewareGroups();
        $web = array_map(fn (string $middleware): string => is_a($middleware, PreventRequestForgery::class, true) ? RequireCsrfToken::class : $middleware, $groups['web'] ?? []);
        $groups['web'] = array_values(array_unique([RequireHttps::class, ...$web, RequireCsrfToken::class, IdentifyVisitor::class]));
        // For clients without cookies, such as agents, which prove themselves with every request instead (ADR-0018).
        $groups[self::STATELESS] = [RequireHttps::class, SubstituteBindings::class, IdentifyClient::class];
        $kernel->setMiddlewareGroups($groups);
        // A limit per person needs to know the person first.
        $kernel->addToMiddlewarePriorityBefore([ThrottleRequests::class, ThrottleRequestsWithRedis::class], IdentifyVisitor::class);

        // Posting and deleting on a screen, per person, or per address before signing in. Through the cache, without
        // administration data: the key names the person only.
        RateLimiter::for('entries', function (): Limit {
            $visitor = $this->app->make(Visitor::class);

            return Limit::perMinute(30)->by($visitor->signIn() === null ? "guest|{$visitor->ip()}" : (string) $visitor->requester());
        });
        // Clients of agents, per address, before anybody signed in (ADR-0021).
        RateLimiter::for('oauth-register', fn (Request $request): array => [
            Limit::perMinute(10)->by("oauth-register|{$request->ip()}"), Limit::perDay(50)->by("oauth-register-day|{$request->ip()}"),
        ]);
        RateLimiter::for('oauth-token', fn (Request $request): Limit => Limit::perMinute(30)->by("oauth-token|{$request->ip()}"));
    }

    private function loadResources(): void
    {
        foreach (['health', 'sign-in', 'oauth', 'admin', 'entries', ...($this->app->environment('local', 'testing') ? ['trial'] : [])] as $routes) {
            $this->loadRoutesFrom(self::ROOT."/routes/{$routes}.php");
        }

        $this->loadViewsFrom(self::ROOT.'/resources/views', 'openbalans');
        Blade::anonymousComponentPath(self::ROOT.'/resources/views/components', 'ob');
        $this->loadTranslationsFrom(self::ROOT.'/lang', 'openbalans');
        $this->loadMigrationsFrom([self::ROOT.'/database/migrations', self::ROOT.'/database/migrations/ledger']);
        $this->publishes([self::ROOT.'/dist' => public_path('vendor/openbalans')], ['openbalans-assets', 'laravel-assets']);
    }

    private function keepAdministrationInJobs(): void
    {
        // Resolved per job, because scoped instances are replaced between requests and jobs.
        Queue::extend('sync', fn (): SyncInAdministration => new SyncInAdministration);
        Queue::createPayloadUsing(fn (): array => app(JobContext::class)->payload());
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => app(JobContext::class)->enter($event->job));
        Event::listen(JobAttempted::class, fn (JobAttempted $event) => app(JobContext::class)->leave($event->job));
    }

    /** The texts of Laravel itself in Dutch. After those of Laravel and before those of the application, which can change them. */
    private function withFrameworkTexts(Loader $loader): Loader
    {
        if (! $loader instanceof FileLoader) {
            return $loader;
        }

        [$framework, $application] = [array_slice($loader->paths(), 0, 1), array_slice($loader->paths(), 1)];

        return new FileLoader($this->app->make('files'), [...$framework, self::ROOT.'/lang/framework', ...$application]);
    }
}
