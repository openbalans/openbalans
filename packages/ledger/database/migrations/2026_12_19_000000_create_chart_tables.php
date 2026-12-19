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
        Schema::create('accounts', function (Blueprint $table): void {
            $this->identify($table);
            $table->string('type', 20);
            $table->string('normal_side', 10);
            $table->dateTime('blocked_at')->nullable();
        });

        Schema::create('account_rgs_mappings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('administration_id');
            $table->unsignedBigInteger('account_id');
            $table->string('rgs_version', 10);
            $table->string('rgs_code');

            $table->unique(['account_id', 'rgs_version']);
            $table->index(['account_id', 'administration_id']);
            // The administration is part of the key, so nothing can refer to another one (DATA-1).
            $table->foreign(['account_id', 'administration_id'])->references(['id', 'administration_id'])->on('accounts');
        });

        Schema::create('journals', function (Blueprint $table): void {
            $this->identify($table);
            $table->string('type', 20);
            $table->unsignedBigInteger('offset_account_id')->nullable();
            $table->char('fixed_currency', 3)->nullable();
            $table->dateTime('blocked_at')->nullable();

            $table->index(['offset_account_id', 'administration_id']);
            $table->foreign(['offset_account_id', 'administration_id'])->references(['id', 'administration_id'])->on('accounts');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journals');
        Schema::dropIfExists('account_rgs_mappings');
        Schema::dropIfExists('accounts');
    }

    private function identify(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('administration_id')->constrained();
        // Text, because SQL Server gives its own type back in capitals.
        $table->char('uuid', 36)->unique();
        // MySQL, MariaDB and SQL Server ignore case and accents by default. PostgreSQL and SQLite compare exactly.
        $exact = ['mysql' => 'utf8mb4_bin', 'mariadb' => 'utf8mb4_bin', 'sqlsrv' => 'Latin1_General_BIN2'][DB::getDriverName()] ?? null;
        $table->addColumn('string', 'code', ['length' => 35, 'collation' => $exact]);
        $table->string('name');
        $table->unique(['administration_id', 'code']);
        $table->unique(['id', 'administration_id']);
    }
};
