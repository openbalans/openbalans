<?php

declare(strict_types=1);

namespace Tests\Support\Members;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Really commits, so a second connection sees the changes. SQLite in memory has only one connection, so it gets a file. */
trait CommitsChanges
{
    use DatabaseMigrations;

    /** @var array<string, string> what another process needs to reach the same database */
    protected array $databaseOfProcess = [];

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite') {
            return;
        }

        $file = sys_get_temp_dir().'/openbalans-'.Str::uuid().'.sqlite';
        touch($file);
        config(['database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => $file]);
        $this->app['db']->purge('sqlite');
        $this->databaseOfProcess = ['DB_URL' => '', 'DB_DATABASE' => $file];
        register_shutdown_function(fn () => File::delete($file));
    }
}
