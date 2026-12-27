<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a person granted their agent in one administration (ADR-0018). Revoked rows stay, so the log keeps referring to them.
        Schema::create('agent_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->index()->constrained('people');
            $table->foreignId('administration_id')->index()->constrained();
            $table->string('label', 100);
            $table->char('token_hash', 64)->unique();
            // The only extension through which its token works.
            $table->string('extension', 100);
            $table->boolean('may_propose');
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_connections');
    }
};
