<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** For TestsSeeAllRows, on the tables of ADR-0020. Never part of an installation. */
return new class extends Migration
{
    private const string OBSERVER = "current_setting('openbalans.observer', true) = 'on'";

    public function up(): void
    {
        foreach ($this->tables() as $table) {
            DB::statement("create policy observer on {$table} using (".self::OBSERVER.') with check ('.self::OBSERVER.')');
        }
    }

    public function down(): void
    {
        foreach ($this->tables() as $table) {
            DB::statement("drop policy if exists observer on {$table}");
        }
    }

    /** @return list<string> */
    private function tables(): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            return [];
        }

        return array_column(DB::select("select relname from pg_class where relnamespace = current_schema()::regnamespace and relkind = 'r' and relrowsecurity"), 'relname');
    }
};
