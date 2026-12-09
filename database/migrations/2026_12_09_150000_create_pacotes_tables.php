<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pacotes de sessões ("4 cortes por R$ 120"). O estabelecimento cadastra o
 * pacote; ao vender, o cliente ganha um saldo. Cada agendamento do serviço
 * consome uma sessão (cancelar devolve; falta consome).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pacotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('servico_id')->constrained('servicos')->cascadeOnDelete();
            $table->string('nome', 120);
            $table->unsignedSmallInteger('sessoes');
            $table->decimal('valor', 10, 2);
            $table->unsignedSmallInteger('validade_dias')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('cliente_pacotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('pacote_id')->nullable()->constrained('pacotes')->nullOnDelete();
            // Cópia do que foi vendido: mudar o pacote depois não altera vendas antigas.
            $table->foreignId('servico_id')->constrained('servicos')->cascadeOnDelete();
            $table->string('nome', 120);
            $table->unsignedSmallInteger('sessoes_total');
            $table->decimal('valor_pago', 10, 2);
            $table->date('comprado_em');
            $table->date('expira_em')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'cliente_id']);
        });

        Schema::table('agendamentos', function (Blueprint $table) {
            $table->foreignId('cliente_pacote_id')->nullable()->after('serie_id')
                ->constrained('cliente_pacotes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cliente_pacote_id');
        });
        Schema::dropIfExists('cliente_pacotes');
        Schema::dropIfExists('pacotes');
    }
};
