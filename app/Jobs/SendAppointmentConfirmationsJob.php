<?php

namespace App\Jobs;

use App\Jobs\Concerns\RegistraFalha;
use App\Models\Agendamento;
use App\Services\OutboundMessageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendAppointmentConfirmationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RegistraFalha, SerializesModels;

    /**
     * Varredura agendada: o scheduler a redispara no próximo ciclo, então não há
     * reexecução automática, e o timeout fica abaixo do retry_after da fila (90s) para o
     * job não ser reentregue enquanto ainda roda.
     */
    public int $tries = 1;

    public int $timeout = 80;

    public function handle(OutboundMessageService $outboundMessages): void
    {
        Agendamento::with('tenant')
            ->whereIn('status', ['agendado', 'confirmado'])
            ->whereNull('confirmation_sent_at')
            ->whereNull('confirmed_by_client_at')
            ->whereBetween('data_hora', [now()->addHours(36), now()->addHours(48)])
            ->whereHas('tenant', fn ($query) => $query
                ->where('whatsapp_conectado', true)
                ->whereIn('subscription_status', ['trial', 'active']))
            ->each(function (Agendamento $agendamento) use ($outboundMessages): void {
                if (! $agendamento->cliente_telefone || ! $agendamento->tenant->confirmacaoAntecipadaAtiva()) {
                    return;
                }

                $data = $agendamento->data_hora->format('d/m \à\s H:i');
                $message = "Olá, {$agendamento->cliente_nome}! Confirma seu agendamento em {$data}? ".EnviarLembretesJob::PEDIDO_CONFIRMACAO;
                $outboundMessages->queue(
                    tenant: $agendamento->tenant,
                    telefone: $agendamento->cliente_telefone,
                    conteudo: $message,
                    purpose: 'appointment_confirmation',
                    idempotencyKey: "appointment-confirmation:{$agendamento->id}",
                    agendamento: $agendamento,
                );
            });
    }

    public function failed(\Throwable $e): void
    {
        $this->registrarFalha($e, null, ['evento' => 'enviar_confirmacoes_agendamento']);
    }
}
