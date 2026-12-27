<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Openbalans\Core\Ledger\LedgerTriggers;

return new class extends Migration
{
    /** The PostgreSQL guard of administrations from before ADR-0020 would not see the rows that row-level security hides; reinstalling is harmless elsewhere. */
    public function up(): void
    {
        LedgerTriggers::create();
    }
};
