<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Resposta do cliente ao pedido de confirmação (lembrete ou confirmação
     * antecipada). O pedido já é marcado por `lembrete_enviado` e
     * `confirmation_sent_at`, e o SIM por `confirmed_by_client_at`; aqui ficam
     * o NÃO e o aviso ao dono de quem não respondeu a tempo.
     */
    public function up(): void
    {
        Schema::table('agendamentos', function (Blueprint $table): void {
            // Cliente respondeu NÃO ao pedido de confirmação.
            $table->timestampTz('recusado_pelo_cliente_em')->nullable();
            // O painel já avisou que este cliente não confirmou (evita aviso repetido).
            $table->timestampTz('alerta_sem_confirmacao_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table): void {
            $table->dropColumn(['recusado_pelo_cliente_em', 'alerta_sem_confirmacao_em']);
        });
    }
};
