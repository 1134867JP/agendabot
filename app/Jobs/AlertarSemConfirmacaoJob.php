<?php

namespace App\Jobs;

use App\Jobs\Concerns\RegistraFalha;
use App\Models\Agendamento;
use App\Models\OperationalEvent;
use App\Services\ConfirmacaoPresencaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Marca os horários em que o cliente recebeu o pedido de confirmação e não
 * respondeu até X horas antes (Regras da agenda; padrão 3h). O painel mostra
 * a pendência na tela Hoje, o selo na linha do atendimento e o aviso no sino.
 * `alerta_sem_confirmacao_em` garante um aviso só por agendamento.
 */
class AlertarSemConfirmacaoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RegistraFalha, SerializesModels;

    /**
     * Varredura agendada: o scheduler a redispara no próximo ciclo, então não há
     * reexecução automática, e o timeout fica abaixo do retry_after da fila (90s) para o
     * job não ser reentregue enquanto ainda roda.
     */
    public int $tries = 1;

    public int $timeout = 80;

    public function handle(ConfirmacaoPresencaService $confirmacoes): void
    {
        // Pré-filtro amplo (o aviso vai até 48h antes); a janela exata é
        // calculada no fuso de cada tenant.
        Agendamento::query()
            ->aguardandoConfirmacao()
            ->whereNull('alerta_sem_confirmacao_em')
            ->where(fn ($q) => $q
                ->whereBetween('data_hora', [now()->subDay(), now()->addDays(3)])
                ->orWhere(fn ($q) => $q
                    ->whereNull('data_hora')
                    ->whereBetween('inicio', [now()->subDay(), now()->addDays(3)])))
            ->whereHas('tenant', fn ($q) => $q->where('ativo', true)
                ->whereIn('subscription_status', ['trial', 'active']))
            ->with('tenant')
            ->withMax(ConfirmacaoPresencaService::relacaoPedidoEnviado(), 'sent_at')
            ->get()
            ->filter(fn (Agendamento $agendamento) => $confirmacoes->deveAlertar($agendamento))
            ->each(function (Agendamento $agendamento): void {
                $marcou = Agendamento::whereKey($agendamento->id)
                    ->whereNull('alerta_sem_confirmacao_em')
                    ->update(['alerta_sem_confirmacao_em' => now()]);

                if ($marcou) {
                    OperationalEvent::record($agendamento->tenant_id, 'appointment_unconfirmed_alert', [
                        'metadata' => ['agendamento_id' => $agendamento->id],
                    ]);
                }
            });
    }

    public function failed(\Throwable $e): void
    {
        $this->registrarFalha($e, null, ['evento' => 'alertar_sem_confirmacao']);
    }
}
