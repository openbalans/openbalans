<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administration_id')->constrained();
            $table->foreignId('parent_id')->nullable()->index();
            $table->string('body');
            $table->integer('views')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administration_id')->constrained();
        });

        Schema::create('note_links', function (Blueprint $table): void {
            $table->foreignId('administration_id')->constrained();
            $table->foreignId('note_id')->index();
            $table->foreignId('linked_id')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('note_links');
        Schema::dropIfExists('drafts');
        Schema::dropIfExists('notes');
    }
};
