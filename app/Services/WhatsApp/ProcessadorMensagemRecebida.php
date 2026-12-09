<?php

namespace App\Services\WhatsApp;

use App\Jobs\ProcessarMensagemWhatsapp;
use App\Models\Tenant;
use App\Services\AvaliacaoService;
use App\Services\ConfirmacaoPresencaService;
use App\Services\ConversaSyncService;
use App\Services\ListaEsperaService;
use App\Services\PreferenciaMensagensService;
use Illuminate\Support\Facades\Log;

/**
 * Pipeline de uma mensagem de entrada já normalizada, comum a todos os provedores
 * (webhook da Evolution e da Meta): registrar, SAIR/VOLTAR, lista de espera,
 * confirmação de presença e, por fim, o bot (com debounce).
 */
class ProcessadorMensagemRecebida
{
    public function __construct(
        private readonly ConversaSyncService $sync,
        private readonly PreferenciaMensagensService $preferencias,
        private readonly ConfirmacaoPresencaService $confirmacoes,
        private readonly ListaEsperaService $listaEspera,
        private readonly AvaliacaoService $avaliacoes,
    ) {}

    public function processar(Tenant $tenant, MensagemRecebida $recebida): void
    {
        $telefone = $recebida->telefone;
        $conteudoClaude = $recebida->texto;
        $evolutionMessageId = $recebida->idExterno;
        $pushName = $recebida->pushName;
        $tipoInterno = $recebida->tipo;

        // fromMe é o eco do que o sistema enviou ou alguém da equipe respondendo
        // pelo WhatsApp do celular. No segundo caso o bot pausa nessa conversa.
        if ($recebida->fromMe) {
            $this->sync->registrarMensagemDoCelular($tenant, $telefone, $conteudoClaude, $evolutionMessageId, $tipoInterno);

            return;
        }

        Log::info('WEBHOOK_MESSAGE_ACCEPTED', ['tenant_id' => $tenant->id, 'message_id' => $evolutionMessageId, 'tipo' => $tipoInterno, 'conteudo_length' => mb_strlen($conteudoClaude)]);

        // Persistir a mensagem imediatamente (Cliente/Conversa/Mensagem com dedup por
        // evolution_message_id). Assim o job consegue detectar, na hora de processar,
        // se chegou mensagem mais nova do mesmo cliente (debounce).
        $mensagem = $this->sync->registrarMensagemRecebida($tenant, $telefone, $conteudoClaude, $evolutionMessageId, $pushName, $tipoInterno);

        if (! $mensagem) {
            // Duplicata (mesmo evolution_message_id) — nada a processar
            return;
        }

        // Botão de confirmar/cancelar do lembrete: ação determinística, sem IA.
        if ($recebida->payloadBotao && $this->confirmacoes->tratarBotao($tenant, $mensagem, $recebida->payloadBotao)) {
            return;
        }

        // SAIR/VOLTAR das mensagens automáticas é tratado aqui, antes do bot e
        // mesmo com bot desligado ou conversa com a equipe: a resposta é fixa e
        // a mensagem não vai para a IA.
        if ($this->preferencias->tratarComandoDoCliente($tenant, $mensagem)) {
            return;
        }

        // SIM/NÃO a uma oferta da lista de espera (horário que vagou). Vem antes do
        // lembrete: a oferta é a mensagem mais recente que o cliente respondeu.
        if ($this->listaEspera->tratarRespostaDoCliente($tenant, $mensagem)) {
            return;
        }

        // Nota de 1 a 5 ao pedido de avaliação: resposta fixa, sem IA.
        if ($this->avaliacoes->tratarResposta($tenant, $mensagem)) {
            return;
        }

        // SIM/NÃO ao pedido de confirmação (lembrete): também tratado aqui, com
        // resposta fixa, porque o lembrete sai mesmo com o bot desligado. Mensagem
        // ambígua ou sem horário aguardando confirmação segue para o bot.
        if ($this->confirmacoes->tratarRespostaDoCliente($tenant, $mensagem)) {
            return;
        }

        // Bot desativado impede apenas a resposta automática. A mensagem precisa
        // continuar salva para aparecer no painel e poder ser assumida pela equipe.
        if (! $tenant->bot_ativo) {
            return;
        }

        $dispatch = ProcessarMensagemWhatsapp::dispatch($tenant, $telefone, $mensagem->id)
            ->onQueue('messages');

        $debounce = (int) config('bot.debounce_seconds', 5);
        if ($debounce > 0) {
            $dispatch->delay(now()->addSeconds($debounce));
        }
    }
}
