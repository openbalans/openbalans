<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Ledger\LedgerTriggers;

return new class extends Migration
{
    /** The guard of administrations from before ADR-0020 would not see the rows that row-level security hides. */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            LedgerTriggers::create();
        }
    }
};
