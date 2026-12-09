<?php

namespace App\Services;

use App\Jobs\EnviarLembretesJob;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\OperationalEvent;
use App\Models\OutboundMessage;
use App\Models\Tenant;
use App\Services\Push\PushService;
use App\Support\Telefone;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pedido de confirmação de presença (lembrete ou confirmação antecipada, os
 * dois terminam com "Responda SIM para confirmar ou NÃO para cancelar"):
 * interpreta a resposta do cliente e diz ao dono quem não respondeu a tempo.
 *
 * Colunas usadas: o pedido é `lembrete_enviado` / `confirmation_sent_at`, o
 * SIM é `confirmed_by_client_at`, o NÃO é `recusado_pelo_cliente_em` e o aviso
 * ao dono é `alerta_sem_confirmacao_em`.
 */
class ConfirmacaoPresencaService
{
    /** Envios que pedem SIM/NÃO ao cliente. */
    public const PROPOSITOS_PEDIDO = ['appointment_reminder', 'appointment_confirmation'];

    /** O dono só é avisado depois de o cliente ter tido pelo menos este tempo para responder. */
    public const MINUTOS_PARA_RESPONDER = 30;

    public function __construct(
        private IntencaoService $intencao,
        private AgendamentoService $agendamentos,
        private OutboundMessageService $outboundMessages,
    ) {}

    /**
     * Chamado na entrada da mensagem, antes do bot. Retorna true quando a
     * mensagem era a resposta ao pedido de confirmação e já foi respondida.
     * Fica com o bot (retorna false): mensagem ambígua, cliente sem horário
     * aguardando confirmação, ou conversa em que o bot/equipe falou depois do
     * pedido (o "sim"/"não" provavelmente responde a eles, não ao lembrete).
     */
    public function tratarRespostaDoCliente(Tenant $tenant, Mensagem $mensagem): bool
    {
        if ($mensagem->tipo !== 'texto') {
            return false;
        }

        $intencao = $this->intencao->detectarConfirmacao((string) $mensagem->conteudo);
        if (! $intencao) {
            return false;
        }

        $conversa = Conversa::where('tenant_id', $tenant->id)->find($mensagem->conversa_id);
        if (! $conversa) {
            return false;
        }

        $pendentes = $this->aguardandoConfirmacao($tenant, $conversa);
        $agendamento = $pendentes->shift();
        if (! $agendamento || $this->conversaContinuouDepoisDoPedido($conversa, $agendamento)) {
            return false;
        }

        $resposta = $intencao === IntencaoService::CONFIRMAR
            ? $this->confirmar($agendamento, $pendentes)
            : $this->recusar($agendamento, $pendentes, $conversa);
        if ($resposta === null) {
            return false;
        }

        $this->outboundMessages->queueConversationMessage(
            $tenant,
            $conversa,
            'bot',
            $resposta,
            $conversa->telefone_cliente,
            'appointment_confirmation_reply',
        );

        return true;
    }

    /**
     * Botão do lembrete (Cloud API): payload `confirm:<id>` ou `cancel:<id>`.
     * Determinístico, sem IA. Só age se o agendamento é deste tenant, do telefone
     * de quem respondeu e ainda aguarda confirmação (futuro, não cancelado);
     * caso contrário responde com gentileza e não altera nada. Retorna false
     * apenas quando o payload não é nosso (segue o fluxo normal).
     */
    public function tratarBotao(Tenant $tenant, Mensagem $mensagem, string $payload): bool
    {
        if (! preg_match('/^(confirm|cancel):(\d+)$/', $payload, $m)) {
            return false;
        }

        $conversa = Conversa::where('tenant_id', $tenant->id)->find($mensagem->conversa_id);
        if (! $conversa) {
            return false;
        }

        // aguardandoConfirmacao já restringe a tenant, telefone/cliente da conversa, status e futuro.
        $pendentes = $this->aguardandoConfirmacao($tenant, $conversa);
        $agendamento = $pendentes->firstWhere('id', (int) $m[2]);
        $resposta = null;

        if ($agendamento) {
            // Sem mencionar os outros horários: o cliente escolheu este pelo botão.
            $resposta = $m[1] === 'confirm'
                ? $this->confirmar($agendamento, collect())
                : $this->recusar($agendamento, collect(), $conversa);
        }

        $this->outboundMessages->queueConversationMessage(
            $tenant,
            $conversa,
            'bot',
            $resposta ?? 'Não encontrei esse horário aguardando confirmação (ele pode já ter sido respondido, cancelado ou ter passado). Se precisar de ajuda, é só me dizer.',
            $conversa->telefone_cliente,
            'appointment_confirmation_reply',
        );

        return true;
    }

    /**
     * Horários futuros do cliente desta conversa que aguardam o SIM/NÃO, do
     * mais próximo para o mais distante.
     *
     * @return Collection<int, Agendamento>
     */
    public function aguardandoConfirmacao(Tenant $tenant, Conversa $conversa): Collection
    {
        $telefones = Telefone::variantes((string) $conversa->telefone_cliente);
        $agora = Carbon::now($tenant->resolvedTimezone());

        return Agendamento::query()
            ->where('tenant_id', $tenant->id)
            ->aguardandoConfirmacao()
            ->where(fn (Builder $q) => $q
                ->whereIn('cliente_telefone', $telefones)
                ->when($conversa->cliente_id, fn (Builder $q) => $q->orWhere('cliente_id', $conversa->cliente_id)))
            ->where(fn (Builder $q) => $q
                ->where('data_hora', '>', now()->subDay())
                ->orWhere(fn (Builder $q) => $q->whereNull('data_hora')->where('inicio', '>', now()->subDay())))
            ->with(['profissional', 'recurso', 'servico', 'itensServico'])
            ->get()
            ->each(fn (Agendamento $a) => $a->setRelation('tenant', $tenant))
            ->filter(fn (Agendamento $a) => EnviarLembretesJob::inicioNoFuso($a)->gt($agora))
            ->sortBy(fn (Agendamento $a) => EnviarLembretesJob::inicioNoFuso($a)->getTimestamp())
            ->values();
    }

    /**
     * Quando o último pedido de SIM/NÃO saiu de fato. Usa o atributo
     * `pedido_enviado_em` se a consulta já o trouxe (withMax).
     */
    public static function pedidoEnviadoEm(Agendamento $agendamento): ?Carbon
    {
        $enviadoEm = array_key_exists('pedido_enviado_em', $agendamento->getAttributes())
            ? $agendamento->getAttribute('pedido_enviado_em')
            : $agendamento->outboundMessages()
                ->whereIn('purpose', self::PROPOSITOS_PEDIDO)
                ->where('status', OutboundMessage::STATUS_SENT)
                ->max('sent_at');

        return $enviadoEm ? Carbon::parse($enviadoEm) : $agendamento->confirmation_sent_at;
    }

    /** Para eager loading: `->withMax(ConfirmacaoPresencaService::relacaoPedidoEnviado(), 'sent_at')`. */
    public static function relacaoPedidoEnviado(): array
    {
        return ['outboundMessages as pedido_enviado_em' => fn ($q) => $q
            ->whereIn('purpose', self::PROPOSITOS_PEDIDO)
            ->where('status', OutboundMessage::STATUS_SENT)];
    }

    /**
     * O dono deve ser avisado agora? Faltam no máximo X horas (Regras da
     * agenda) para o horário, ele ainda não começou e o cliente já teve
     * MINUTOS_PARA_RESPONDER desde o pedido. Sem opt-out: quem saiu dos
     * lembretes aparece como "não recebe lembretes", não como "sem resposta".
     */
    public function deveAlertar(Agendamento $agendamento): bool
    {
        $tenant = $agendamento->tenant;
        $agora = Carbon::now($tenant->resolvedTimezone());
        $inicio = EnviarLembretesJob::inicioNoFuso($agendamento);

        if ($inicio->lte($agora) || $agora->lt($inicio->copy()->subHours($tenant->horasAlertaSemConfirmacao()))) {
            return false;
        }

        $pedido = self::pedidoEnviadoEm($agendamento);
        if ($pedido && $pedido->gt(now()->subMinutes(self::MINUTOS_PARA_RESPONDER))) {
            return false;
        }

        return $this->outboundMessages->podeEnviarAutomatica(
            $tenant->id,
            (string) $agendamento->cliente_telefone,
            $agendamento->cliente_id,
        );
    }

    /**
     * Horários de hoje (fuso do estabelecimento), ainda por começar, em que o
     * dono já foi avisado de que o cliente não confirmou.
     *
     * @param  Builder|Relation  $agendamentos  consulta já restrita ao tenant (e ao profissional, se for o caso)
     * @return Collection<int, Agendamento>
     */
    public function semConfirmacaoHoje(Builder|Relation $agendamentos, Tenant $tenant): Collection
    {
        $tz = $tenant->resolvedTimezone();
        $agora = Carbon::now($tz);
        $fimDia = $agora->copy()->endOfDay();

        $lista = (clone $agendamentos)
            ->aguardandoConfirmacao()
            ->whereNotNull('alerta_sem_confirmacao_em')
            ->where(fn ($q) => $q
                ->whereBetween('data_hora', [$agora->copy()->startOfDay()->format('Y-m-d H:i:s'), $fimDia->format('Y-m-d H:i:s')])
                ->orWhere(fn ($q2) => $q2
                    ->whereNull('data_hora')
                    ->whereBetween('inicio', [$agora->copy()->startOfDay()->utc(), $fimDia->copy()->utc()])))
            ->get()
            ->each(fn (Agendamento $a) => $a->setRelation('tenant', $tenant))
            ->filter(fn (Agendamento $a) => EnviarLembretesJob::inicioNoFuso($a)->gt($agora));

        $saiu = $this->quemNaoRecebeLembretes($tenant, $lista);

        return $lista->reject($saiu)
            ->sortBy(fn (Agendamento $a) => EnviarLembretesJob::inicioNoFuso($a)->getTimestamp())
            ->values();
    }

    /**
     * Devolve um teste "este agendamento é de quem não recebe mensagens
     * automáticas?" resolvido com uma consulta só para a lista toda.
     *
     * @param  Collection<int, Agendamento>  $agendamentos
     * @return callable(Agendamento): bool
     */
    public function quemNaoRecebeLembretes(Tenant $tenant, Collection $agendamentos): callable
    {
        if ($agendamentos->isEmpty()) {
            return fn () => false;
        }

        $telefones = $agendamentos->pluck('cliente_telefone')->filter()
            ->flatMap(fn ($t) => Telefone::variantes((string) $t))->unique()->values();
        $ids = $agendamentos->pluck('cliente_id')->filter()->unique()->values();

        $sairam = Cliente::query()
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('mensagens_automaticas_desativadas_em')
            ->where(fn ($q) => $q->whereIn('telefone', $telefones)->orWhereIn('id', $ids))
            ->get(['id', 'telefone']);

        $idsSairam = $sairam->pluck('id')->all();
        $telefonesSairam = $sairam->pluck('telefone')->flatMap(fn ($t) => Telefone::variantes((string) $t))->all();

        return fn (Agendamento $a) => in_array($a->cliente_id, $idsSairam, true)
            || ($a->cliente_telefone && array_intersect(Telefone::variantes((string) $a->cliente_telefone), $telefonesSairam) !== []);
    }

    /** "hoje às 15:00", "amanhã às 9:30", "sexta-feira, 12/12 às 15:00". */
    public static function quando(Agendamento $agendamento): string
    {
        $inicio = EnviarLembretesJob::inicioNoFuso($agendamento)->locale('pt_BR');
        $hoje = Carbon::now($agendamento->tenant->resolvedTimezone());
        $dia = match (true) {
            $inicio->isSameDay($hoje) => 'hoje',
            $inicio->isSameDay($hoje->copy()->addDay()) => 'amanhã',
            default => $inicio->translatedFormat('l, d/m'),
        };

        return "{$dia} às {$inicio->format('H:i')}";
    }

    private function confirmar(Agendamento $agendamento, Collection $outros): ?string
    {
        $confirmou = DB::transaction(function () use ($agendamento): bool {
            $atual = Agendamento::whereKey($agendamento->id)->aguardandoConfirmacao()->lockForUpdate()->first();
            if (! $atual) {
                return false;
            }

            $atual->update(['status' => 'confirmado', 'confirmed_by_client_at' => now()]);

            return true;
        });
        if (! $confirmou) {
            return null;
        }

        $this->registrarEvento($agendamento, 'appointment_confirmed_by_client');

        $texto = "Presença confirmada! ✅\n".$this->resumo($agendamento).".\nTe esperamos!";
        if ($outros->isNotEmpty()) {
            $texto .= "\n\nConfirmei o seu horário mais próximo. Você também tem horário "
                .$outros->map(fn (Agendamento $a) => self::quando($a))->join('; ', ' e ')
                .'. Se precisar mudar algo, é só falar.';
        }

        return $texto;
    }

    /**
     * NÃO: cancela pelo AgendamentoService (o horário volta para a agenda) e
     * guarda que foi o cliente quem recusou. Se o estabelecimento não deixa o
     * cliente cancelar pelo WhatsApp, o horário fica e a equipe é chamada.
     */
    private function recusar(Agendamento $agendamento, Collection $outros, Conversa $conversa): ?string
    {
        $podeCancelar = (bool) ($agendamento->tenant->regrasAgendamentoConfig()['permite_cliente_cancelar'] ?? true);

        $recusou = DB::transaction(function () use ($agendamento, $podeCancelar): bool {
            $atual = Agendamento::whereKey($agendamento->id)->aguardandoConfirmacao()->lockForUpdate()->first();
            if (! $atual) {
                return false;
            }

            $atual->update(['recusado_pelo_cliente_em' => now()]);
            if ($podeCancelar) {
                $this->agendamentos->cancelar($atual);
            }

            return true;
        });
        if (! $recusou) {
            return null;
        }

        $this->registrarEvento($agendamento, 'appointment_declined_by_client', ['cancelado' => $podeCancelar]);

        if (! $podeCancelar) {
            $transferiu = Conversa::whereKey($conversa->id)
                ->where('status_v2', 'ativa')
                ->update(['status_v2' => 'aguardando_humano']);
            if ($transferiu > 0) {
                app(PushService::class)->pediuAtendente($conversa);
            }

            return 'Entendi! Avisei a equipe que você não poderá vir '.self::quando($agendamento)
                .'. Alguém vai falar com você por aqui para combinar.';
        }

        $texto = 'Pronto, seu horário de '.self::quando($agendamento).' foi cancelado e já está livre na agenda.'
            ."\n\nQuer remarcar? É só me dizer o melhor dia e horário.";
        if ($outros->isNotEmpty()) {
            $texto .= "\n\nCancelei só o horário mais próximo. Continua marcado: "
                .$outros->map(fn (Agendamento $a) => self::quando($a))->join('; ', ' e ').'.';
        }

        return $texto;
    }

    /**
     * Se o bot ou a equipe mandou mensagem depois do pedido, o "sim"/"não"
     * provavelmente responde a essa mensagem; quem decide é o bot.
     */
    private function conversaContinuouDepoisDoPedido(Conversa $conversa, Agendamento $agendamento): bool
    {
        $pedido = self::pedidoEnviadoEm($agendamento);

        return $pedido !== null && $conversa->mensagens()
            ->where('remetente', '!=', 'cliente')
            ->where('enviada_em', '>', $pedido)
            ->exists();
    }

    /** "*hoje às 15:00*: Corte com Asafe" */
    private function resumo(Agendamento $agendamento): string
    {
        $detalhe = collect([
            $agendamento->descricaoServicos(),
            $agendamento->profissional?->nome ? 'com '.$agendamento->profissional->nome : $agendamento->recurso?->nome,
        ])->filter()->join(' ');

        return '*'.self::quando($agendamento).'*'.($detalhe !== '' ? ": {$detalhe}" : '');
    }

    private function registrarEvento(Agendamento $agendamento, string $tipo, array $extra = []): void
    {
        OperationalEvent::record($agendamento->tenant_id, $tipo, [
            'metadata' => array_merge([
                'agendamento_id' => $agendamento->id,
                'origem' => 'resposta_ao_pedido_de_confirmacao',
            ], $extra),
        ]);
    }
}
