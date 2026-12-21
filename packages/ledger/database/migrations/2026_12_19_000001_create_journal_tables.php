<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_years', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administration_id')->constrained();
            $table->char('uuid', 36)->unique();
            $table->date('starts_on');
            $table->date('ends_on');
            // The first part of the entry numbers, because two short years can have the same label (LED-7).
            $table->string('number_prefix', 20);

            $table->unique(['id', 'administration_id']);
            $table->unique(['administration_id', 'starts_on']);
            $table->unique(['administration_id', 'number_prefix']);
        });

        Schema::create('periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administration_id')->constrained();
            $table->unsignedBigInteger('fiscal_year_id');
            $table->smallInteger('number');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->dateTime('closed_at')->nullable();

            $table->unique(['id', 'fiscal_year_id', 'administration_id']);
            $table->index(['administration_id', 'starts_on']);
            $table->unique(['fiscal_year_id', 'number']);
            $table->index(['fiscal_year_id', 'administration_id']);
            $table->foreign(['fiscal_year_id', 'administration_id'])->references(['id', 'administration_id'])->on('fiscal_years');
        });

        Schema::create('journal_entries', $this->entries(...));
        $this->uniqueWhenFilled('journal_entries', ['journal_id', 'fiscal_year_id', 'number'], 'number');
        $this->uniqueWhenFilled('journal_entries', ['reverses_entry_id'], 'reverses_entry_id');
        Schema::create('journal_lines', $this->lines(...));

        Schema::create('journal_sequences', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('administration_id');
            $table->unsignedBigInteger('journal_id');
            $table->unsignedBigInteger('fiscal_year_id');
            $table->integer('last_number');

            $table->unique(['journal_id', 'fiscal_year_id']);
            $table->index(['fiscal_year_id', 'administration_id']);
            $table->foreign(['journal_id', 'administration_id'])->references(['id', 'administration_id'])->on('journals');
            $table->foreign(['fiscal_year_id', 'administration_id'])->references(['id', 'administration_id'])->on('fiscal_years');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_sequences');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('periods');
        Schema::dropIfExists('fiscal_years');
    }

    private function entries(Blueprint $table): void
    {
        $table->id();
        $table->unsignedBigInteger('administration_id');
        $table->char('uuid', 36)->unique();
        $table->unsignedBigInteger('journal_id');
        $table->unsignedBigInteger('fiscal_year_id');
        $table->unsignedBigInteger('period_id');
        $table->string('status', 10);
        $table->string('kind', 20);
        $table->integer('number')->nullable();
        $table->date('entry_date');
        $table->date('document_date')->nullable();
        $table->string('description');
        $table->string('reason', 1000)->nullable();

        foreach (['source_type' => 50, 'source_id' => 100, 'source_version' => 50, 'source_part' => 50] as $column => $length) {
            $table->addColumn('string', $column, ['length' => $length, 'collation' => $this->exact()]);
        }

        // Of the content that the source offered, so a retry is recognised after the draft was edited.
        $table->char('source_hash', 64);
        $table->string('rule_code', 50)->nullable();
        $table->string('rule_version', 50)->nullable();
        $table->unsignedBigInteger('reverses_entry_id')->nullable();

        // As text such as "user:5", because AI and the system are no users.
        $table->string('created_by', 100);
        $table->string('proposed_by', 100)->nullable();
        $table->string('approved_by', 100)->nullable();
        $table->string('on_behalf_of', 100)->nullable();
        $table->string('channel', 20);
        $table->dateTime('posted_at')->nullable();

        $table->unique(['id', 'administration_id']);
        $table->unique(['administration_id', 'source_type', 'source_id', 'source_version', 'source_part'], 'journal_entries_source_unique');
        // For the list of entries, newest first, with or without a filter on journal or status.
        $table->index(['administration_id', 'entry_date', 'id']);
        $table->index(['administration_id', 'journal_id', 'entry_date', 'id'], 'journal_entries_journal_list_index');
        $table->index(['administration_id', 'status', 'entry_date', 'id'], 'journal_entries_status_list_index');
        $table->index(['journal_id', 'administration_id']);
        $table->index(['period_id', 'fiscal_year_id', 'administration_id'], 'journal_entries_period_index');
        // The administration is part of every key, so an entry cannot refer to another one (DATA-1), nor to a period of another year.
        $table->foreign(['journal_id', 'administration_id'])->references(['id', 'administration_id'])->on('journals');
        $table->foreign(['period_id', 'fiscal_year_id', 'administration_id'], 'journal_entries_period_foreign')->references(['id', 'fiscal_year_id', 'administration_id'])->on('periods');
        $table->foreign(['reverses_entry_id', 'administration_id'])->references(['id', 'administration_id'])->on('journal_entries');
    }

    private function lines(Blueprint $table): void
    {
        $table->id();
        $table->unsignedBigInteger('administration_id');
        $table->unsignedBigInteger('journal_entry_id');
        $table->integer('line_no');
        $table->string('line_kind', 30);
        $table->unsignedBigInteger('account_id');
        $table->bigInteger('amount');
        $table->char('currency', 3);
        $table->smallInteger('currency_exponent');
        $table->bigInteger('base_amount');
        // SQLite would make a float of a decimal column. The database never calculates with a rate.
        DB::getDriverName() === 'sqlite' ? $table->string('rate', 25)->nullable() : $table->decimal('rate', 24, 12)->nullable();
        $table->string('rate_basis', 20)->nullable();
        $table->date('rate_date')->nullable();
        $table->string('rate_source', 50)->nullable();
        $table->string('description')->nullable();

        $table->unique(['journal_entry_id', 'line_no']);
        $table->index(['journal_entry_id', 'administration_id']);
        $table->index(['account_id', 'administration_id']);
        // No cascade: MySQL and MariaDB fire no triggers for rows that a foreign key deletes.
        $table->foreign(['journal_entry_id', 'administration_id'])->references(['id', 'administration_id'])->on('journal_entries');
        $table->foreign(['account_id', 'administration_id'])->references(['id', 'administration_id'])->on('accounts');
    }

    /** @param  list<string>  $columns */
    private function uniqueWhenFilled(string $table, array $columns, string $filled): void
    {
        // SQL Server takes two NULLs for the same value.
        $where = ['sqlsrv' => " where {$filled} is not null"][DB::getDriverName()] ?? '';

        DB::statement("create unique index {$table}_{$filled}_unique on {$table} (".implode(', ', $columns).')'.$where);
    }

    /** MySQL, MariaDB and SQL Server ignore case and accents by default. */
    private function exact(): ?string
    {
        return ['mysql' => 'utf8mb4_bin', 'mariadb' => 'utf8mb4_bin', 'sqlsrv' => 'Latin1_General_BIN2'][DB::getDriverName()] ?? null;
    }
};
