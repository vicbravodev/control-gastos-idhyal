<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Copia el modo de cada paso al crear la cadena, para que editar la política
 * no cambie las solicitudes en curso. Las filas viejas quedan en null y siguen
 * usando la política vigente.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['expense_request_approvals', 'vacation_request_approvals'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('step_mode', 32)->nullable()->after('approver_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['expense_request_approvals', 'vacation_request_approvals'] as $table) {
            if (! Schema::hasTable($table)) {
                continue; // vacaciones ya se borró (2026_12_21_000005)
            }
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('step_mode');
            });
        }
    }
};
