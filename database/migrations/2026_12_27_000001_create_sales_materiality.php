<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Materialidad de ventas: empresas cliente, los servicios que se les dan, las facturas que se
 * les emiten por cada servicio y la evidencia de cada factura. Nada se borra (CFF).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            // Empresa elegida de informe mensual; null = dada de alta aquí.
            $table->unsignedBigInteger('informes_id')->nullable()->unique();
            $table->string('name');
            $table->string('rfc', 13)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('client_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('issued_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_service_id')->constrained()->restrictOnDelete();
            $table->string('cfdi_uuid', 64)->nullable()->unique();
            $table->string('serie', 32)->nullable();
            $table->string('folio', 64)->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->unsignedBigInteger('total_cents');
            $table->string('receptor_rfc', 20)->nullable();
            $table->string('receptor_nombre')->nullable();
            $table->string('metodo_pago', 8)->nullable();
            $table->string('forma_pago', 8)->nullable();
            $table->json('conceptos')->nullable();
            $table->string('sat_estado', 20)->nullable();
            $table->boolean('sat_efos')->nullable();
            $table->string('sat_receptor_69b', 30)->nullable();
            $table->timestamp('sat_checked_at')->nullable();
            $table->date('collected_on')->nullable();
            $table->unsignedBigInteger('collected_amount_cents')->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_user_id')->nullable()->constrained('users');
        });

        Schema::create('issued_invoice_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('issued_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->text('note')->nullable();
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_user_id')->nullable()->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_invoice_evidence');
        Schema::dropIfExists('issued_invoices');
        Schema::dropIfExists('client_services');
        Schema::dropIfExists('clients');
    }
};
