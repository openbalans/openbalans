<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passkey_challenges', function (Blueprint $table): void {
            $table->string('purpose', 20)->default('sign_in');
            // See SetupFor: the hash of a link or the number of a user.
            $table->string('made_for', 100)->nullable();
            $table->string('webauthn_handle', 43)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('passkey_challenges', fn (Blueprint $table) => $table->dropColumn(['purpose', 'made_for', 'webauthn_handle']));
    }
};
