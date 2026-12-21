<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            // Cada empresa invita desde su dominio (notificaciones@idhyal.com, notificaciones@conasim.com).
            $table->string('mail_from')->nullable();
            // Dónde recibe los avisos, si no es su dirección pública (en local: http://laravel.test).
            $table->string('webhook_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('oauth_clients', fn (Blueprint $table) => $table->dropColumn(['mail_from', 'webhook_url']));
    }
};
