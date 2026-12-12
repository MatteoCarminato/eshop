<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Telefone (WhatsApp) dos clientes do ERP Consoft. O CLIENTE_CLI do ERP não
 * tem celular preenchido, então o BI guarda aqui, por código do cliente no
 * ERP (CLIENTE_CLI.CODCLI), o número digitado na aba "Clientes sumidos".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_client_contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('erp_code')->unique();
            $table->string('phone', 30);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_client_contacts');
    }
};
