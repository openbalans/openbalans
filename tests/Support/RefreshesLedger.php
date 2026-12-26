<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * RefreshDatabase, but it empties every table after each test instead of rolling back a transaction: SQL Server ends the
 * whole transaction when a trigger refuses a statement.
 */
trait RefreshesLedger
{
    use RefreshDatabase;

    public function beginDatabaseTransaction(): void
    {
        $name = config()->string('database.default');

        $this->beforeApplicationDestroyed(function () use ($name): void {
            if ($this->usingInMemoryDatabase($name)) {
                // It lives as long as its connection, and migrate:fresh makes a new one.
                RefreshDatabaseState::$inMemoryConnections[$name] = DB::connection($name)->getPdo();
            } else {
                // A failed test may leave a transaction open.
                DB::purge($name);
            }

            EmptyTables::in(DB::connection($name));
        });
    }
}
