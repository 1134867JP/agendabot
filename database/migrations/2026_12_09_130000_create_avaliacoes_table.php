<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Nota de 1 a 5 pedida pelo WhatsApp depois do atendimento. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avaliacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agendamento_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('profissionais')->nullOnDelete();
            $table->string('telefone', 30);
            $table->unsignedTinyInteger('nota')->nullable();
            $table->timestamp('pedida_em');
            $table->timestamp('respondida_em')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'respondida_em']);
            $table->index(['tenant_id', 'telefone', 'pedida_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avaliacoes');
    }
};
