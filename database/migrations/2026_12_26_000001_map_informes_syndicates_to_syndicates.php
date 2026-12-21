<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * En informes los sindicatos son ramas («Alimentos FESIL», «Comercio FENASIP»…); aquí, quien emite el recibo
 * (FESIL, FENASIP…). Varias ramas caen en un mismo sindicato de aquí, así que la pareja va en su propia tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('informes_syndicates', function (Blueprint $table) {
            $table->unsignedBigInteger('informes_id')->primary();
            $table->string('name');
            $table->foreignId('syndicate_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::table('syndicates', function (Blueprint $table) {
            $table->dropUnique(['informes_id']);
            $table->dropColumn('informes_id');
        });
    }

    public function down(): void
    {
        Schema::table('syndicates', fn (Blueprint $table) => $table->unsignedBigInteger('informes_id')->nullable()->unique());
        Schema::dropIfExists('informes_syndicates');
    }
};
