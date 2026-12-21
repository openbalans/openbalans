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
        // These ignore case and accents by default. PostgreSQL and SQLite compare exactly.
        $exact = match (DB::getDriverName()) {
            'mysql', 'mariadb' => 'utf8mb4_bin',
            'sqlsrv' => 'Latin1_General_BIN2',
            default => null,
        };

        Schema::create('people', function (Blueprint $table) use ($exact): void {
            $table->id();
            $table->string('name');
            $email = $table->string('email', 254)->unique();

            if ($exact !== null) {
                $email->collation($exact);
            }

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('people');
    }
};
