<?php

namespace App\Services;

use App\Models\Agendamento;
use App\Models\Avaliacao;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\OutboundMessage;
use App\Models\Tenant;
use App\Services\Push\NotificacaoPush;
use App\Services\Push\PushService;
use App\Support\Telefone;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pede uma nota de 1 a 5 pelo WhatsApp depois do atendimento e registra a
 * resposta. Nota alta: agradece e, se houver, convida para avaliar no Google.
 * Nota baixa: agradece, pede o motivo e passa a conversa para a equipe.
 */
class AvaliacaoService
{
    /** Depois disso, um número solto do cliente não é mais lido como nota. */
    public const HORAS_PARA_RESPONDER = 48;

    public function __construct(
        private OutboundMessageService $outboundMessages,
        private PushService $push,
    ) {}

    /** Enfileira o pedido de nota. False quando já foi pedido ou o cliente saiu das automáticas. */
    public function pedir(Agendamento $agendamento): bool
    {
        $tenant = $agendamento->tenant;
        $telefone = $agendamento->cliente_telefone ?? $agendamento->cliente?->telefone;
        if (! $telefone) {
            return false;
        }

        return DB::transaction(function () use ($agendamento, $tenant, $telefone) {
            $avaliacao = Avaliacao::firstOrCreate(
                ['agendamento_id' => $agendamento->id],
                [
                    'tenant_id' => $tenant->id,
                    'cliente_id' => $agendamento->cliente_id,
                    'profissional_id' => $agendamento->profissional_id,
                    'telefone' => $telefone,
                    'pedida_em' => now(),
                ],
            );
            if (! $avaliacao->wasRecentlyCreated) {
                return false;
            }

            $outbound = $this->outboundMessages->queue(
                tenant: $tenant,
                telefone: $telefone,
                conteudo: self::mensagemPedido($agendamento),
                purpose: 'review_request',
                idempotencyKey: "review-request:{$agendamento->id}",
                agendamento: $agendamento,
            );

            return $outbound !== null;
        });
    }

    public static function mensagemPedido(Agendamento $agendamento): string
    {
        $primeiroNome = trim(explode(' ', trim((string) $agendamento->cliente_nome))[0] ?? '');
        $saudacao = $primeiroNome !== '' && mb_strtolower($primeiroNome) !== 'cliente' ? "Oi, {$primeiroNome}!" : 'Oi!';
        $com = $agendamento->profissional?->nome ? " com {$agendamento->profissional->nome}" : '';

        return "{$saudacao} Obrigado por vir na {$agendamento->tenant->nome} 😊\n"
            ."De 1 a 5, que nota você dá para o atendimento{$com}? Responda só com o número.";
    }

    /**
     * Lê "5", "nota 4", "⭐⭐⭐⭐" como nota. Qualquer outra coisa é null e a
     * mensagem segue para o bot normalmente.
     */
    public static function extrairNota(string $texto): ?int
    {
        $texto = trim(mb_strtolower($texto));
        if (preg_match('/^(?:nota\s*)?([1-5])(?:\s*(?:estrelas?|\/\s*5|de\s*5))?\s*[!.]*$/u', $texto, $m)) {
            return (int) $m[1];
        }
        $estrelas = preg_replace('/[\x{FE0F}\s]/u', '', $texto);
        if ($estrelas !== '' && preg_match('/^(?:⭐|🌟|★){1,5}$/u', $estrelas)) {
            return mb_strlen($estrelas);
        }

        return null;
    }

    /** Chamado na entrada da mensagem, antes do bot. True quando era a nota e já foi respondida. */
    public function tratarResposta(Tenant $tenant, Mensagem $mensagem): bool
    {
        if ($mensagem->tipo !== 'texto') {
            return false;
        }
        $nota = self::extrairNota((string) $mensagem->conteudo);
        if ($nota === null) {
            return false;
        }

        $conversa = Conversa::where('tenant_id', $tenant->id)->find($mensagem->conversa_id);
        if (! $conversa) {
            return false;
        }

        $avaliacao = Avaliacao::where('tenant_id', $tenant->id)
            ->whereIn('telefone', Telefone::variantes($conversa->telefone_cliente))
            ->whereNull('respondida_em')
            ->where('pedida_em', '>=', now()->subHours(self::HORAS_PARA_RESPONDER))
            ->latest('pedida_em')
            ->first();
        if (! $avaliacao || $this->conversaContinuouDepois($conversa, $avaliacao->pedida_em, $mensagem->id)) {
            return false;
        }

        $avaliacao->update(['nota' => $nota, 'respondida_em' => now()]);
        $config = $tenant->avaliacaoConfig();

        if ($nota >= 4) {
            $resposta = "Muito obrigado pela nota {$nota}! 🙌";
            if ($config['link_google']) {
                $resposta .= "\n\nSe puder, deixe sua avaliação no Google também, ajuda muito: {$config['link_google']}";
            }
        } else {
            $resposta = 'Obrigado por avisar. Pode contar o que não foi bom? Alguém da equipe vai ler e falar com você.';
            Conversa::whereKey($conversa->id)->where('status_v2', 'ativa')->update(['status_v2' => 'aguardando_humano']);
            $this->push->notificar($tenant, new NotificacaoPush(
                titulo: "Avaliação {$nota} de 5",
                corpo: ($avaliacao->agendamento?->cliente_nome ?? $conversa->telefone_cliente).' deu nota baixa. Veja a conversa.',
                url: route('tenant.conversas.index', ['conversa' => $conversa->id]),
                tag: "avaliacao-{$avaliacao->id}",
            ), $avaliacao->profissional_id);
        }

        $this->outboundMessages->queueConversationMessage($tenant, $conversa, 'bot', $resposta, $conversa->telefone_cliente, 'review_reply');

        return true;
    }

    /**
     * Bot, equipe ou outra mensagem automática (lembrete, oferta da lista de
     * espera) saíram depois do pedido: o número é resposta a outra coisa.
     */
    private function conversaContinuouDepois(Conversa $conversa, Carbon $pedidaEm, int $mensagemAtualId): bool
    {
        $escreveramDepois = $conversa->mensagens()
            ->where('id', '!=', $mensagemAtualId)
            ->whereIn('remetente', ['bot', 'humano'])
            ->where('enviada_em', '>', $pedidaEm)
            ->exists();

        return $escreveramDepois || OutboundMessage::where('tenant_id', $conversa->tenant_id)
            ->whereIn('telefone', Telefone::variantes($conversa->telefone_cliente))
            ->where('purpose', '!=', 'review_request')
            ->whereNull('conversa_id')
            ->where('created_at', '>', $pedidaEm)
            ->exists();
    }

    /**
     * Resumo para o painel: média geral, distribuição e média por profissional.
     *
     * @return array{media: ?float, total: int, pedidas: int, distribuicao: array<int,int>, por_profissional: list<array{nome: string, media: float, total: int}>}
     */
    public function resumo(Tenant $tenant, Carbon $de, Carbon $ate, ?int $profissionalId = null): array
    {
        $base = Avaliacao::where('avaliacoes.tenant_id', $tenant->id)
            ->whereBetween('pedida_em', [$de, $ate])
            ->when($profissionalId, fn ($q) => $q->where('avaliacoes.profissional_id', $profissionalId));
        $respondidas = (clone $base)->whereNotNull('nota');

        $distribuicao = array_fill(1, 5, 0);
        foreach ((clone $respondidas)->selectRaw('nota, COUNT(*) AS total')->groupBy('nota')->pluck('total', 'nota') as $nota => $total) {
            $distribuicao[(int) $nota] = (int) $total;
        }

        $porProfissional = (clone $respondidas)
            ->join('profissionais', 'profissionais.id', '=', 'avaliacoes.profissional_id')
            ->selectRaw('profissionais.nome, AVG(avaliacoes.nota) AS media, COUNT(*) AS total')
            ->groupBy('profissionais.id', 'profissionais.nome')
            ->orderByDesc('media')
            ->get()
            ->map(fn ($linha) => ['nome' => $linha->nome, 'media' => round((float) $linha->media, 1), 'total' => (int) $linha->total])
            ->all();

        $total = array_sum($distribuicao);
        $media = $total > 0 ? round(array_sum(array_map(fn ($n, $q) => $n * $q, array_keys($distribuicao), $distribuicao)) / $total, 1) : null;

        return [
            'media' => $media,
            'total' => $total,
            'pedidas' => (clone $base)->count(),
            'distribuicao' => $distribuicao,
            'por_profissional' => $porProfissional,
        ];
    }
}
