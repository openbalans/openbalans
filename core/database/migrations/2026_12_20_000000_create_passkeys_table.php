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
        // These ignore case by default, and then two different keys could count as one. PostgreSQL and SQLite compare exactly.
        $exact = match (DB::getDriverName()) {
            'mysql', 'mariadb' => 'utf8mb4_bin',
            'sqlsrv' => 'Latin1_General_BIN2',
            default => null,
        };

        Schema::create('passkeys', function (Blueprint $table) use ($exact): void {
            $table->id();
            $table->foreignId('user_id')->index()->constrained('people');
            $table->string('name');
            // Base64url. The longest unique index that all supported databases allow.
            $credentialId = $table->string('credential_id', 700)->unique();

            if ($exact !== null) {
                $credentialId->collation($exact);
            }

            // JSON as text, so every database stores it the same way.
            $table->text('credential');
            $table->dateTime('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('passkey_challenges', function (Blueprint $table): void {
            $table->id();
            $table->char('challenge_hash', 64)->unique();
            $table->dateTime('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passkey_challenges');
        Schema::dropIfExists('passkeys');
    }
};
