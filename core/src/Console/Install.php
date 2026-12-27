<?php

declare(strict_types=1);

namespace Openbalans\Core\Console;

use Illuminate\Console\Command;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Installation\InstallationRefusal;
use Openbalans\Core\Actions\Installation\StartInstallation;
use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\RowSecurity;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Installation\AppUrl;
use Openbalans\Core\Models\GrantedRight;
use Openbalans\Core\Models\Installation;
use Openbalans\Core\Models\Invitation;
use Throwable;

/** Checks the server and shows the link for the first administrator. Never asks for a password, which would stay in the history. */
final class Install extends Command
{
    protected $signature = 'openbalans:install';

    protected $description = 'Check this server and make a link for the first administrator';

    public function handle(Entrance $entrance, Runner $runner, AppUrl $appUrl, RowSecurity $rows): int
    {
        $problems = $this->problems($appUrl);
        array_map($this->components->error(...), $problems);

        if ($problems !== []) {
            return self::FAILURE;
        }

        if (filter_var(trim($appUrl->host(), '[]'), FILTER_VALIDATE_IP) !== false) {
            $this->components->warn('APP_URL is an IP address. Passkeys need a host name, so people will need a password with an app.');
        }

        if ($rows->isIgnored()) {
            $this->components->warn('The database login is a superuser or has BYPASSRLS, so PostgreSQL ignores row-level security and only the application keeps administrations apart. Use an ordinary login that owns the tables.');
        }

        try {
            $output = $entrance->enterInstallation(
                EntryPoint::Command, new Requester(RequesterKind::System, 'command'), fn (): Output => $runner->run(StartInstallation::class, new NoInput),
            );
        } catch (Refused $refused) {
            $this->components->error($refused->refusal === InstallationRefusal::HAS_ADMINISTRATOR
                ? 'This installation already has an administrator. Run php artisan openbalans:recover when they cannot sign in.'
                : "Nothing has changed ({$refused->refusal}).");

            return self::FAILURE;
        }

        $this->components->info('Open this link within an hour to make the first account. It works once, and earlier links no longer work.');
        // After the #, which browsers do not send, so the token stays out of the logs of web servers.
        $this->line("{$appUrl->url()}/invitation#{$output->token}");

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function problems(AppUrl $appUrl): array
    {
        $hasTables = $this->hasTables();

        return array_keys(array_filter([
            'PHP has no Argon2id, which is needed to store passwords.' => ! in_array('argon2id', password_algos(), true),
            'APP_KEY is missing. Run php artisan key:generate.' => config('app.key') === null || config('app.key') === '',
            'APP_URL needs a host name, such as https://books.example.org.' => $appUrl->host() === '',
            'APP_URL has to start with https, except on localhost.' => $appUrl->host() !== '' && ! $appUrl->isOwnComputer() && ! str_starts_with($appUrl->url(), 'https://'),
            'The database cannot be reached or its tables are missing. Run php artisan migrate.' => ! $hasTables,
            'The table installation has lost its only row. Add it with this SQL: insert into installation (created_at) values (current_timestamp).' => $hasTables && ! Installation::query()->exists(),
        ]));
    }

    private function hasTables(): bool
    {
        try {
            foreach ([GrantedRight::class, Installation::class, Invitation::class] as $model) {
                $model::query()->exists();
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
