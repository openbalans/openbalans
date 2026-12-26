<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A row for every extension that is on. Turning it off removes the row; the security log keeps the history.
        Schema::create('extensions', function (Blueprint $table): void {
            $table->id();
            $table->string('package', 100)->unique();
            // What the administrator saw and approved, so a later version cannot ask for more unnoticed.
            $table->string('version', 100);
            $table->string('capabilities', 100);
            $table->boolean('all_administrations');
            $table->foreignId('enabled_by')->nullable()->constrained('people');
            $table->timestamps();
        });

        Schema::create('extension_administrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('extension_id')->constrained()->cascadeOnDelete();
            $table->foreignId('administration_id')->constrained();
            $table->unique(['extension_id', 'administration_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extension_administrations');
        Schema::dropIfExists('extensions');
    }
};
