<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horário fixo: o mesmo cliente, no mesmo dia da semana e hora, a cada uma ou
 * duas semanas (mensalista da quadra, cliente de toda sexta na barbearia).
 * Cada ocorrência é um agendamento comum, ligado à série por serie_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agendamento_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->unsignedTinyInteger('intervalo_semanas')->default(1);
            // Hora local (fuso do estabelecimento) e dados copiados para cada ocorrência.
            $table->string('hora', 5);
            $table->json('modelo');
            // Próxima data ainda não gerada; null quando a série acabou.
            $table->date('proxima_data')->nullable();
            // Última data da série; null = sem fim (gerada aos poucos pelo agendador).
            $table->date('termina_em')->nullable();
            $table->boolean('ativa')->default(true);
            $table->timestamp('encerrada_em')->nullable();
            $table->timestamps();

            $table->index(['ativa', 'proxima_data']);
        });

        Schema::table('agendamentos', function (Blueprint $table) {
            $table->foreignId('serie_id')->nullable()->after('cliente_id')
                ->constrained('agendamento_series')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('serie_id');
        });
        Schema::dropIfExists('agendamento_series');
    }
};
