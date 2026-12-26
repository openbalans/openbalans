<?php

declare(strict_types=1);

namespace Tests\Support\Members;

use Illuminate\Contracts\Console\Kernel;
use Tests\Support\RefreshesLedger;
use Tests\Support\TemplateDatabase;

/**
 * Really commits, so a second connection sees the changes. SQLite in memory has only one connection, so it gets a copy
 * of a migrated file. The other databases are migrated once and emptied after each test.
 */
trait CommitsChanges
{
    use RefreshesLedger {
        refreshDatabase as refreshSharedDatabase;
    }

    /** @var array<string, string> what another process needs to reach the same database */
    protected array $databaseOfProcess = [];

    public function refreshDatabase(): void
    {
        if (config('database.default') !== 'sqlite') {
            $this->refreshSharedDatabase();

            return;
        }

        $this->beforeRefreshingDatabase();
        $file = TemplateDatabase::copy('sqlite', 'default', function (): void {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());
            $this->app[Kernel::class]->setArtisan(null);
        });
        $this->databaseOfProcess = ['DB_URL' => '', 'DB_DATABASE' => $file];
        $this->beforeApplicationDestroyed(fn () => TemplateDatabase::delete('sqlite', $file));
        $this->afterRefreshingDatabase();
    }
}
