<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vacaciones se mudó a otro sistema: borra sus tablas y lo que quedaba de ellas
 * en tablas compartidas (políticas, permisos, eventos, adjuntos y avisos).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('document_events')
            ->where('subject_type', 'vacation_request')
            ->orWhereIn('event_type', ['vacation_request_expired', 'vacation_entitlement_adjusted'])
            ->delete();
        DB::table('attachments')->where('attachable_type', 'vacation_request')->delete();
        DB::table('notifications')->where('type', 'like', '%VacationRequests%')->delete();

        foreach (['vacation_request_approvals', 'vacation_requests', 'vacation_entitlement_adjustments', 'vacation_entitlements', 'vacation_rules', 'holidays'] as $table) {
            Schema::dropIfExists($table);
        }

        // Pasos y role_permissions se van en cascada.
        DB::table('approval_policies')->where('document_type', 'vacation_request')->delete();
        DB::table('permissions')
            ->where('slug', 'like', 'vacation%')
            ->orWhereIn('slug', ['admin.holidays.manage', 'report.vacations.view'])
            ->delete();
    }

    // ponytail: sin vuelta atrás; los datos de vacaciones viven ahora en el otro sistema.
    public function down(): void {}
};
