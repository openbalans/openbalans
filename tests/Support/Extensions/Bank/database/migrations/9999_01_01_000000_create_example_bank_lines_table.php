<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Only registered by the tests, never run.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('example_bank_lines', function (Blueprint $table): void {
            $table->id();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('example_bank_lines');
    }
};
