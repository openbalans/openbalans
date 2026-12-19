<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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

            $table->unique(['id', 'administration_id']);
            $table->unique(['administration_id', 'starts_on']);
        });

        Schema::create('periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administration_id')->constrained();
            $table->unsignedBigInteger('fiscal_year_id');
            $table->smallInteger('number');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->dateTime('closed_at')->nullable();

            $table->unique(['id', 'administration_id']);
            $table->index(['administration_id', 'starts_on']);
            $table->unique(['fiscal_year_id', 'number']);
            $table->index(['fiscal_year_id', 'administration_id']);
            $table->foreign(['fiscal_year_id', 'administration_id'])->references(['id', 'administration_id'])->on('fiscal_years');
        });

        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('administration_id');
            $table->unsignedBigInteger('period_id');
            $table->date('entry_date');
            $table->string('description');
            $table->string('status', 10);
            $table->dateTime('finalized_at')->nullable();

            $table->unique(['id', 'administration_id']);
            $table->index(['period_id', 'administration_id']);
            $table->index(['administration_id', 'entry_date', 'id']);
            // The administration is part of the key, so an entry cannot use the period of another one (DATA-1).
            $table->foreign(['period_id', 'administration_id'])->references(['id', 'administration_id'])->on('periods');
        });

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('administration_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->bigInteger('base_amount');
            $table->string('description')->nullable();

            $table->index(['journal_entry_id', 'administration_id']);
            // No cascade: MySQL and MariaDB fire no triggers for rows that a foreign key deletes.
            $table->foreign(['journal_entry_id', 'administration_id'])->references(['id', 'administration_id'])->on('journal_entries');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('periods');
        Schema::dropIfExists('fiscal_years');
    }
};
