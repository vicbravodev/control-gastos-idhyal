<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_requests', function (Blueprint $table): void {
            // Excedente que autorizó la ampliación, encima de lo aprobado.
            $table->unsignedBigInteger('over_cap_approved_cents')->nullable()->after('approved_amount_cents');
        });
    }

    public function down(): void
    {
        Schema::table('expense_requests', function (Blueprint $table): void {
            $table->dropColumn('over_cap_approved_cents');
        });
    }
};
