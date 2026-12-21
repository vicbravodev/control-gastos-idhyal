<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_policy_steps', function (Blueprint $table): void {
            // El paso solo se pide si el monto solicitado pasa de esta cantidad. Null: siempre.
            $table->unsignedBigInteger('min_amount_cents')->nullable()->after('step_mode');
        });
    }

    public function down(): void
    {
        Schema::table('approval_policy_steps', function (Blueprint $table): void {
            $table->dropColumn('min_amount_cents');
        });
    }
};
