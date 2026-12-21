<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Con informes conectado, las empresas vienen de allá: cada sindicato y cada copia de empresa saben su id en informes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('syndicates', fn (Blueprint $table) => $table->unsignedBigInteger('informes_id')->nullable()->unique());
        // No único: una empresa renombrada en informes deja una copia por nombre (los recibos viejos no cambian).
        Schema::table('companies', fn (Blueprint $table) => $table->unsignedBigInteger('informes_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('syndicates', fn (Blueprint $table) => $table->dropColumn('informes_id'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('informes_id'));
    }
};
