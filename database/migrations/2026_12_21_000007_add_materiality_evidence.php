<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_concepts', function (Blueprint $table): void {
            // Qué evidencia pide el concepto al comprobar (App\Enums\EvidenceProfile).
            $table->string('evidence_profile', 30)->default('ninguno')->after('is_active');
        });

        Schema::table('expense_requests', function (Blueprint $table): void {
            // Datos del viaje: obligatorios cuando el concepto es de viáticos.
            $table->string('trip_destination')->nullable()->after('concept_description');
            $table->date('trip_starts_on')->nullable()->after('trip_destination');
            $table->date('trip_ends_on')->nullable()->after('trip_starts_on');
            $table->string('trip_purpose', 500)->nullable()->after('trip_ends_on');
        });

        Schema::create('expense_report_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_report_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->text('note')->nullable();
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_report_evidence');

        Schema::table('expense_requests', function (Blueprint $table): void {
            $table->dropColumn(['trip_destination', 'trip_starts_on', 'trip_ends_on', 'trip_purpose']);
        });

        Schema::table('expense_concepts', function (Blueprint $table): void {
            $table->dropColumn('evidence_profile');
        });
    }
};
