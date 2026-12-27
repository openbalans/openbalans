<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** On PostgreSQL the database itself keeps administrations apart too, see ADR-0020. Other databases rely on the core alone. */
return new class extends Migration
{
    /** Only rows of the administration that RowSecurity set. */
    private const array TABLES = [
        'accounts', 'account_rgs_mappings', 'journals', 'fiscal_years', 'periods', 'journal_entries', 'journal_lines', 'journal_sequences', 'action_log',
    ];

    /** Also every row inside AcrossAdministrations, for the classes that reach several administrations. */
    private const array ACROSS = ['memberships', 'invitations', 'agent_connections', 'extension_administrations'];

    private const string ADMINISTRATION = "administration_id = nullif(current_setting('openbalans.administration', true), '')::bigint";

    private const string INSTALLATION = "current_setting('openbalans.scope', true) = 'installation'";

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([...self::TABLES, ...self::ACROSS] as $table) {
            $wrapped = DB::getQueryGrammar()->wrapTable($table);
            DB::statement("alter table {$wrapped} enable row level security");
            // Otherwise the owner of the table, usually the login of the application, would see every row.
            DB::statement("alter table {$wrapped} force row level security");
            DB::statement('create policy administration on '.$wrapped.' using ('.self::ADMINISTRATION.') with check ('.self::ADMINISTRATION.')');

            if (in_array($table, self::ACROSS, true)) {
                DB::statement('create policy installation on '.$wrapped.' using ('.self::INSTALLATION.') with check ('.self::INSTALLATION.')');
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([...self::TABLES, ...self::ACROSS] as $table) {
            $wrapped = DB::getQueryGrammar()->wrapTable($table);
            DB::statement("drop policy if exists installation on {$wrapped}");
            DB::statement("drop policy if exists administration on {$wrapped}");
            DB::statement("alter table {$wrapped} no force row level security");
            DB::statement("alter table {$wrapped} disable row level security");
        }
    }
};
