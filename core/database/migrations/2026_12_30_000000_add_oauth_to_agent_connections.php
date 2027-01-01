<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Signing in an agent with OAuth: one grant, whose tokens cover one agent connection per chosen administration (ADR-0021). */
return new class extends Migration
{
    public function up(): void
    {
        // For the whole installation: a client registers before anybody chose an administration.
        Schema::create('oauth_clients', function (Blueprint $table): void {
            $table->id();
            $table->string('client_id', 50)->unique();
            // What the client says it is, cleaned; nobody checked it.
            $table->string('name', 100);
            $table->text('redirect_uris');
            $table->timestamps();
        });

        // No administration of its own: its connections each have one, and keep the rules of ADR-0018.
        Schema::create('agent_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->index()->constrained('people');
            $table->foreignId('oauth_client_id')->index()->constrained('oauth_clients');
            $table->string('extension', 100);
            $table->string('label', 100);
            // Null until the client exchanged its code. Not unique, because SQL Server allows only one null in a unique column.
            $table->char('token_hash', 64)->nullable()->index();
            $table->dateTime('access_expires_at')->nullable();
            $table->char('refresh_token_hash', 64)->nullable();
            // The same for every refresh token of the grant, so one that was used already is recognised.
            $table->char('refresh_family_hash', 64)->nullable()->index();
            // From the first tokens on, and not moved by a refresh: then the person gives access again.
            $table->dateTime('refresh_expires_at')->nullable()->index();
            $table->dateTime('revoked_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('oauth_codes', function (Blueprint $table): void {
            $table->id();
            $table->char('code_hash', 64)->unique();
            $table->foreignId('oauth_client_id')->index()->constrained('oauth_clients');
            $table->foreignId('agent_grant_id')->index()->constrained('agent_grants');
            $table->string('redirect_uri', 2000);
            $table->char('code_challenge', 43);
            $table->string('resource', 2000);
            $table->dateTime('expires_at')->index();
            // Kept after use, so a second use is recognised and revokes the grant.
            $table->dateTime('used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('agent_connections', function (Blueprint $table): void {
            // Null for a connection of the command, which has a token of its own that works until it is disconnected.
            $table->foreignId('agent_grant_id')->nullable()->index()->constrained('agent_grants');
        });
    }

    public function down(): void
    {
        Schema::table('agent_connections', function (Blueprint $table): void {
            $table->dropForeign(['agent_grant_id']);
            $table->dropIndex(['agent_grant_id']);
            $table->dropColumn('agent_grant_id');
        });
        Schema::dropIfExists('oauth_codes');
        Schema::dropIfExists('agent_grants');
        Schema::dropIfExists('oauth_clients');
    }
};
