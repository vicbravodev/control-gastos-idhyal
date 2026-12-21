<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada cliente OAuth es un sistema (gastos IDHYAL, gastos CONASIM). Su secreto del aviso va cifrado.
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->text('webhook_secret')->nullable();
        });

        // A qué sistema entra cada persona.
        Schema::create('account_client', function (Blueprint $table) {
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->primary(['account_id', 'client_id']);
        });

        // Bitácora del panel: quién cambió qué.
        Schema::create('account_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('action', 64);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_events');
        Schema::dropIfExists('account_client');
        Schema::table('oauth_clients', fn (Blueprint $table) => $table->dropColumn('webhook_secret'));
    }
};
