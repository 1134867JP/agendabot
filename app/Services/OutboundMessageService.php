<?php

namespace App\Services;

use App\Jobs\SendOutboundMessageJob;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\OutboundMessage;
use App\Models\Tenant;
use App\Support\Telefone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class OutboundMessageService
{
    public function queueConversationMessage(
        Tenant $tenant,
        Conversa $conversa,
        string $remetente,
        string $conteudo,
        string $telefone,
        string $purpose = 'conversation',
    ): Mensagem {
        [$mensagem, $outbound] = DB::transaction(function () use ($tenant, $conversa, $remetente, $conteudo, $telefone, $purpose): array {
            $mensagem = $conversa->registrarMensagem($remetente, $conteudo);
            $outbound = $this->create(
                tenant: $tenant,
                telefone: $telefone,
                conteudo: $conteudo,
                purpose: $purpose,
                idempotencyKey: "conversation-message:{$mensagem->id}",
                conversa: $conversa,
                mensagem: $mensagem,
            );

            return [$mensagem, $outbound];
        });

        $this->dispatchIfPending($outbound);

        return $mensagem;
    }

    /**
     * Enfileira um envio que não é resposta direta numa conversa. Quando o
     * propósito é automático (OutboundMessage::PROPOSITOS_AUTOMATICOS) e o
     * cliente respondeu SAIR, nada é criado e o retorno é null.
     */
    public function queue(
        Tenant $tenant,
        string $telefone,
        string $conteudo,
        string $purpose,
        string $idempotencyKey,
        ?Agendamento $agendamento = null,
    ): ?OutboundMessage {
        $automatica = OutboundMessage::ehAutomatica($purpose);
        if ($automatica && ! $this->podeEnviarAutomatica($tenant->id, $telefone, $agendamento?->cliente_id)) {
            Log::info('MENSAGEM_AUTOMATICA_NAO_ENVIADA_OPT_OUT', [
                'tenant_id' => $tenant->id,
                'purpose' => $purpose,
                'agendamento_id' => $agendamento?->id,
            ]);

            return null;
        }

        $outbound = DB::transaction(function () use ($tenant, $telefone, $conteudo, $purpose, $idempotencyKey, $agendamento, $automatica): OutboundMessage {
            $outbound = $this->create(
                tenant: $tenant,
                telefone: $telefone,
                conteudo: $conteudo,
                purpose: $purpose,
                idempotencyKey: $idempotencyKey,
                agendamento: $agendamento,
            );

            // Barrada antes porque o cliente tinha saído e agora voltou: a mesma
            // chave de idempotência volta para a fila em vez de ficar parada.
            if ($automatica && $outbound->status === OutboundMessage::STATUS_SKIPPED) {
                $outbound->update(['status' => OutboundMessage::STATUS_PENDING, 'last_error' => null]);
            }

            return $outbound;
        });

        $this->dispatchIfPending($outbound);

        return $outbound;
    }

    /**
     * Ponto único para "posso mandar uma mensagem automática para este número?".
     * Falso se algum cliente do tenant com o mesmo telefone (em qualquer formato)
     * ou o cliente informado pediu para sair. Respostas ao cliente e mensagens
     * escritas pela equipe não passam por aqui.
     */
    public function podeEnviarAutomatica(int $tenantId, string $telefone, ?int $clienteId = null): bool
    {
        $variantes = Telefone::variantes($telefone);

        return ! Cliente::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('mensagens_automaticas_desativadas_em')
            ->where(fn ($query) => $query
                ->whereIn('telefone', $variantes)
                ->when($clienteId, fn ($query) => $query->orWhere('id', $clienteId)))
            ->exists();
    }

    public function dispatchIfPending(OutboundMessage $outbound): void
    {
        if ($outbound->status !== OutboundMessage::STATUS_PENDING) {
            return;
        }

        SendOutboundMessageJob::dispatch($outbound->id)->onQueue('messages');
    }

    private function create(
        Tenant $tenant,
        string $telefone,
        string $conteudo,
        string $purpose,
        string $idempotencyKey,
        ?Conversa $conversa = null,
        ?Mensagem $mensagem = null,
        ?Agendamento $agendamento = null,
    ): OutboundMessage {
        $telefone = preg_replace('/\D+/', '', $telefone) ?? '';

        if ($telefone === '') {
            throw new InvalidArgumentException('O telefone da mensagem de saída é obrigatório.');
        }

        $meta = $tenant->whatsapp_provider === 'meta_cloud';
        if ($meta && ! $tenant->temCredenciaisMeta()) {
            throw new InvalidArgumentException('O tenant não concluiu a conexão com o WhatsApp oficial da Meta.');
        }

        if (! $meta && ! $tenant->evolution_instance) {
            throw new InvalidArgumentException('O tenant não possui uma instância do WhatsApp configurada.');
        }

        return OutboundMessage::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'tenant_id' => $tenant->id,
                'conversa_id' => $conversa?->id,
                'mensagem_id' => $mensagem?->id,
                'agendamento_id' => $agendamento?->id,
                'telefone' => $telefone,
                'conteudo' => $conteudo,
                'purpose' => $purpose,
                'status' => OutboundMessage::STATUS_PENDING,
            ],
        );
    }
}
