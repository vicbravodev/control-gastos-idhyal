<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_reports', function (Blueprint $table): void {
            // Estado del CFDI según el servicio de consulta del SAT (null = aún sin consultar).
            $table->string('sat_estado', 20)->nullable()->after('cfdi_has_hidrocarburos_complement');
            $table->boolean('sat_efos')->nullable()->after('sat_estado');
            // Situación del emisor en la lista 69-B al momento de la revisión.
            $table->string('sat_emisor_69b', 20)->nullable()->after('sat_efos');
            $table->timestamp('sat_checked_at')->nullable()->after('sat_emisor_69b');
        });

        Schema::create('sat_69b_taxpayers', function (Blueprint $table): void {
            $table->id();
            $table->string('rfc', 13)->unique();
            $table->string('name')->nullable();
            $table->string('situation', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sat_69b_taxpayers');

        Schema::table('expense_reports', function (Blueprint $table): void {
            $table->dropColumn(['sat_estado', 'sat_efos', 'sat_emisor_69b', 'sat_checked_at']);
        });
    }
};
