<?php

declare(strict_types=1);

namespace Openbalans\Platform\Console;

use Illuminate\Console\Command;
use Openbalans\Contracts\Actions\Output;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Installation\InstallationRefusal;
use Openbalans\Platform\Actions\Installation\StartInstallation;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\GrantedRight;
use Openbalans\Platform\Models\Installation;
use Openbalans\Platform\Models\Invitation;
use Throwable;

/** Checks the server and shows the link for the first administrator. Never asks for a password, which would stay in the history. */
final class Install extends Command
{
    protected $signature = 'openbalans:install';

    protected $description = 'Check this server and make a link for the first administrator';

    public function handle(Entrance $entrance, Runner $runner): int
    {
        $url = rtrim(config()->string('app.url'), '/');
        $host = parse_url($url, PHP_URL_HOST);
        $problems = $this->problems($url, is_string($host) ? $host : '');
        array_map($this->components->error(...), $problems);

        if ($problems !== []) {
            return self::FAILURE;
        }

        if (filter_var(trim((string) $host, '[]'), FILTER_VALIDATE_IP) !== false) {
            $this->components->warn('APP_URL is an IP address. Passkeys need a host name, so people will need a password with an app.');
        }

        try {
            $output = $entrance->enterInstallation(
                EntryPoint::Command, new Requester(RequesterKind::System, 'command'), fn (): Output => $runner->run(StartInstallation::class, new NoInput),
            );
        } catch (Refused $refused) {
            $this->components->error($refused->refusal === InstallationRefusal::HAS_ADMINISTRATOR
                ? 'This installation already has an administrator.'
                : "Nothing has changed ({$refused->refusal}).");

            return self::FAILURE;
        }

        $this->components->info('Open this link within an hour to make the first account. It works once, and earlier links no longer work.');
        // After the #, which browsers do not send, so the token stays out of the logs of web servers.
        $this->line("{$url}/invitation#{$output->token}");

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function problems(string $url, string $host): array
    {
        $isLocal = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);

        $hasTables = $this->hasTables();

        return array_keys(array_filter([
            'PHP has no Argon2id, which is needed to store passwords.' => ! in_array('argon2id', password_algos(), true),
            'APP_KEY is missing. Run php artisan key:generate.' => config('app.key') === null || config('app.key') === '',
            'APP_URL needs a host name, such as https://books.example.org.' => $host === '',
            'APP_URL has to start with https, except on localhost.' => $host !== '' && ! $isLocal && ! str_starts_with($url, 'https://'),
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
