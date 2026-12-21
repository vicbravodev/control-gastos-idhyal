<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Distingue a quien se importó sin correo de quien ya recibió su invitación.
        Schema::table('accounts', fn (Blueprint $table) => $table->timestamp('invited_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('invited_at'));
    }
};
