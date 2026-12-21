<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            // false: el rol y el alcance se dan en el propio sistema (Informes), no desde la ficha de cuentas.
            $table->boolean('manages_access')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('oauth_clients', fn (Blueprint $table) => $table->dropColumn('manages_access'));
    }
};
