<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sindicatos, a quién se le asigna cada uno, sus empresas afiliadas y los recibos que emiten.
 * Solo se usan en marcas con los módulos syndicates y receipts (config/brand.php).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('syndicates', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('short_name', 64)->nullable();
            // Encabezado del recibo: domicilio, registro federal y la ciudad que va antes de la fecha.
            $table->text('address')->nullable();
            $table->string('registration', 64)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('syndicate_user', function (Blueprint $table) {
            $table->foreignId('syndicate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['syndicate_id', 'user_id']);
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('syndicate_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['syndicate_id', 'name']);
        });

        Schema::create('syndicate_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('syndicate_id')->constrained()->restrictOnDelete();
            // Consecutivo por sindicato; un cancelado conserva su folio.
            $table->unsignedInteger('folio');
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->text('concept');
            $table->date('issued_on');
            $table->foreignId('issued_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->unique(['syndicate_id', 'folio']);
        });

        Schema::table('expense_requests', function (Blueprint $table) {
            $table->foreignId('syndicate_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expense_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('syndicate_id');
        });
        Schema::dropIfExists('syndicate_receipts');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('syndicate_user');
        Schema::dropIfExists('syndicates');
    }
};
