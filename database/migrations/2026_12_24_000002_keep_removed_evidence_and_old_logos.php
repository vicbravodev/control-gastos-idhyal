<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Nada se borra: la evidencia quitada queda marcada y cada sindicato guarda sus logos anteriores.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_report_evidence', function (Blueprint $table): void {
            $table->softDeletes();
            $table->foreignId('deleted_by_user_id')->nullable()->constrained('users');
        });

        Schema::table('syndicates', function (Blueprint $table): void {
            $table->json('previous_logos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('syndicates', function (Blueprint $table): void {
            $table->dropColumn('previous_logos');
        });

        Schema::table('expense_report_evidence', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('deleted_by_user_id');
            $table->dropSoftDeletes();
        });
    }
};
