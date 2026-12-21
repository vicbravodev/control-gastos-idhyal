<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // La persona en cuentas. Solo se enlaza por aquí, nunca por correo.
            $table->uuid('cuentas_id')->nullable()->unique();
            // Última versión que llegó de cuentas; los avisos viejos se ignoran.
            $table->unsignedInteger('cuentas_version')->default(0);
            // Quien entra por cuentas no tiene contraseña aquí.
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['cuentas_id']);
            $table->dropColumn(['cuentas_id', 'cuentas_version']);
        });
    }
};
