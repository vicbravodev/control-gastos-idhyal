<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicated = DB::table('payments')
            ->select('expense_request_id')
            ->groupBy('expense_request_id')
            ->havingRaw('count(*) > 1')
            ->pluck('expense_request_id');

        if ($duplicated->isNotEmpty()) {
            throw new RuntimeException(
                'Hay solicitudes con más de un pago (ids: '.$duplicated->implode(', ').'). Revísalas antes de migrar.'
            );
        }

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['expense_request_id']);
            $table->unique('expense_request_id');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique(['expense_request_id']);
            $table->index('expense_request_id');
        });
    }
};
