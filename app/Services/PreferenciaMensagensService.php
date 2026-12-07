<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\OperationalEvent;
use App\Models\Tenant;
use App\Support\Telefone;
use Illuminate\Support\Facades\DB;

/**
 * Liga/desliga as mensagens automáticas de um cliente: pelo próprio cliente
 * (respondendo SAIR/VOLTAR no WhatsApp) ou pela equipe no painel. A decisão
 * de envio fica em OutboundMessageService::podeEnviarAutomatica().
 */
class PreferenciaMensagensService
{
    public const RESPOSTA_SAIR = 'Pronto, você não vai mais receber lembretes automáticos. Para voltar, responda VOLTAR.';

    public const RESPOSTA_VOLTAR = 'Pronto, você voltou a receber os lembretes automáticos. Para parar, responda SAIR.';

    public function __construct(
        private IntencaoService $intencao,
        private OutboundMessageService $outboundMessages,
    ) {}

    /**
     * Chamado na entrada da mensagem, antes do bot. Retorna true quando a
     * mensagem era SAIR/VOLTAR e já foi respondida: ela não segue para a IA.
     * VOLTAR só é comando para quem saiu; para os demais, "voltar" é conversa
     * normal (ex.: voltar uma etapa) e segue para o bot.
     */
    public function tratarComandoDoCliente(Tenant $tenant, Mensagem $mensagem): bool
    {
        if ($mensagem->tipo !== 'texto') {
            return false;
        }

        $comando = $this->intencao->detectarPreferenciaMensagens((string) $mensagem->conteudo);
        if (! $comando) {
            return false;
        }

        $conversa = Conversa::where('tenant_id', $tenant->id)->find($mensagem->conversa_id);
        $cliente = $conversa?->cliente_id
            ? Cliente::where('tenant_id', $tenant->id)->find($conversa->cliente_id)
            : null;
        if (! $conversa || ! $cliente) {
            return false;
        }

        if ($comando === IntencaoService::VOLTAR_MENSAGENS_AUTOMATICAS) {
            if ($this->outboundMessages->podeEnviarAutomatica($tenant->id, $conversa->telefone_cliente, $cliente->id)) {
                return false;
            }

            $this->reativar($cliente, Cliente::ALTERADO_PELO_CLIENTE, $conversa->telefone_cliente);
            $resposta = self::RESPOSTA_VOLTAR;
        } else {
            $this->desativar($cliente, Cliente::ALTERADO_PELO_CLIENTE, $conversa->telefone_cliente);
            $resposta = self::RESPOSTA_SAIR;
        }

        $this->outboundMessages->queueConversationMessage(
            $tenant,
            $conversa,
            'bot',
            $resposta,
            $conversa->telefone_cliente,
            'automatic_messages_preference',
        );

        return true;
    }

    /**
     * Marca o cliente (e os cadastros do mesmo telefone em outro formato) como
     * fora das mensagens automáticas. Repetir SAIR mantém a data original.
     */
    public function desativar(Cliente $cliente, string $origem, ?string $telefoneDaConversa = null, ?int $userId = null): void
    {
        $this->alterar($cliente, false, $origem, $telefoneDaConversa, $userId);
    }

    public function reativar(Cliente $cliente, string $origem, ?string $telefoneDaConversa = null, ?int $userId = null): void
    {
        $this->alterar($cliente, true, $origem, $telefoneDaConversa, $userId);
    }

    private function alterar(Cliente $cliente, bool $aceita, string $origem, ?string $telefoneDaConversa, ?int $userId): void
    {
        $telefones = array_values(array_unique(array_merge(
            Telefone::variantes((string) $cliente->telefone),
            $telefoneDaConversa ? Telefone::variantes($telefoneDaConversa) : [],
        )));

        DB::transaction(function () use ($cliente, $aceita, $origem, $telefones): void {
            $clientes = Cliente::query()
                ->where('tenant_id', $cliente->tenant_id)
                ->where(fn ($query) => $query->whereKey($cliente->id)->orWhereIn('telefone', $telefones));

            $alteracao = [
                'mensagens_automaticas_alteradas_em' => now(),
                'mensagens_automaticas_alteradas_por' => $origem,
            ];

            if ($aceita) {
                $clientes->whereNotNull('mensagens_automaticas_desativadas_em')
                    ->update($alteracao + ['mensagens_automaticas_desativadas_em' => null]);
            } else {
                $clientes->whereNull('mensagens_automaticas_desativadas_em')
                    ->update($alteracao + ['mensagens_automaticas_desativadas_em' => now()]);
            }
        });

        OperationalEvent::record($cliente->tenant_id, $aceita ? 'automatic_messages_enabled' : 'automatic_messages_disabled', [
            'metadata' => array_filter([
                'cliente_id' => $cliente->id,
                'origem' => $origem,
                'user_id' => $userId,
            ]),
        ]);

        $cliente->refresh();
    }
}
