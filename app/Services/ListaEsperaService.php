<?php

namespace App\Services;

use App\Exceptions\HorarioIndisponivelException;
use App\Jobs\EnviarLembretesJob;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\ListaEspera;
use App\Models\ListaEsperaOferta;
use App\Models\Mensagem;
use App\Models\OperationalEvent;
use App\Models\Tenant;
use App\Support\Telefone;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lista de espera: quando um horário é cancelado, o primeiro da fila que serve
 * (serviço, profissional, dia e faixa de horário) recebe a oferta por WhatsApp
 * e tem alguns minutos para responder SIM. Quem responde SIM dentro do prazo
 * fica com o horário (criado pelo AgendamentoService, com o mesmo lock da
 * agenda); NÃO ou silêncio passa a vez para o próximo.
 *
 * Garantias: no máximo uma oferta pendente por vaga (índice parcial no banco +
 * advisory lock), e nenhuma pessoa recebe duas vezes a mesma vaga.
 */
class ListaEsperaService
{
    /** Primeira chave do advisory lock das ofertas por profissional (a segunda é o id dele). */
    private const LOCK_OFERTAS = 7302;

    /** Depois disso, um SIM a uma oferta que acabou não é mais tratado como resposta a ela. */
    private const HORAS_PARA_AVISAR_OFERTA_ENCERRADA = 2;

    public function __construct(
        private AgendamentoService $agendamentos,
        private CatalogoServicos $catalogo,
        private OutboundMessageService $outboundMessages,
        private IntencaoService $intencao,
        private ConfirmacaoPresencaService $confirmacoes,
    ) {}

    // ── Oferta ─────────────────────────────────────────────────────────────

    /**
     * Oferece o horário do agendamento cancelado ao primeiro da fila que serve.
     * Não faz nada se já existe oferta pendente ou aceita para a vaga, se o
     * horário foi ocupado de novo, se já passou ou ninguém da lista serve.
     */
    public function ofertarVaga(Agendamento $cancelado): ?ListaEsperaOferta
    {
        $tenant = $cancelado->tenant;
        if ($cancelado->status !== 'cancelado' || ! $cancelado->profissional_id || ! $this->tenantPodeEnviar($tenant)) {
            return null;
        }
        $cancelado->setRelation('tenant', $tenant);

        $tz = $tenant->resolvedTimezone();
        $inicio = EnviarLembretesJob::inicioNoFuso($cancelado);
        $duracao = (int) ($cancelado->duracao_minutos ?: ($cancelado->fim && $cancelado->inicio ? $cancelado->inicio->diffInMinutes($cancelado->fim) : 30));
        $fim = $inicio->copy()->addMinutes($duracao);

        // O cliente precisa ter tempo de responder e ainda poder marcar (antecedência mínima).
        $limite = $inicio->copy()->subMinutes($tenant->regrasAgendamentoConfig()['antecedencia_minima_minutos']);
        if ($limite->lte(Carbon::now($tz))) {
            return null;
        }

        while (true) {
            $oferta = DB::transaction(function () use ($cancelado, $tenant, $inicio, $fim, $duracao, $limite): ?ListaEsperaOferta {
                DB::select('SELECT pg_advisory_xact_lock(?, ?)', [self::LOCK_OFERTAS, $cancelado->profissional_id]);

                $vaga = $this->vagasDoMesmoHorario($tenant->id, $cancelado->profissional_id, $inicio);
                if ($vaga->whereIn('status', [ListaEsperaOferta::PENDENTE, ListaEsperaOferta::ACEITA])->isNotEmpty()) {
                    return null;
                }
                if (! $this->agendamentos->profissionalLivre($tenant, (int) $cancelado->profissional_id, $inicio, $fim)) {
                    return null;
                }

                $jaOferecidas = $vaga->pluck('lista_espera_id')->all();
                foreach ($this->candidatos($cancelado, $inicio, $duracao, $jaOferecidas) as $entrada) {
                    $expiraEm = min(now()->addMinutes($tenant->minutosOfertaListaEspera()), $limite->copy()->setTimezone(now()->timezone));

                    $oferta = ListaEsperaOferta::create([
                        'tenant_id' => $tenant->id,
                        'lista_espera_id' => $entrada->id,
                        'agendamento_cancelado_id' => $cancelado->id,
                        'profissional_id' => $cancelado->profissional_id,
                        'vaga_inicio' => $inicio->format('Y-m-d H:i:s'),
                        'vaga_duracao_minutos' => $duracao,
                        'status' => $this->outboundMessages->podeEnviarAutomatica($tenant->id, $entrada->cliente_telefone, $entrada->cliente_id)
                            ? ListaEsperaOferta::PENDENTE
                            : ListaEsperaOferta::SEM_ENVIO,
                        'enviada_em' => now(),
                        'expira_em' => $expiraEm,
                    ]);
                    if ($oferta->status === ListaEsperaOferta::SEM_ENVIO) {
                        continue; // saiu das mensagens automáticas: pula para o próximo
                    }

                    $entrada->update(['status' => ListaEspera::STATUS_OFERECIDO]);

                    return $oferta;
                }

                return null;
            });

            if (! $oferta) {
                return null;
            }

            // Fora da transação, para o job de envio já enxergar a mensagem.
            $outbound = $this->outboundMessages->queue(
                $tenant,
                $oferta->listaEspera->cliente_telefone,
                $this->textoDaOferta($oferta, $cancelado, $tenant),
                'waitlist_offer',
                "lista-espera-oferta:{$oferta->id}",
            );
            if ($outbound) {
                OperationalEvent::record($tenant->id, 'waitlist_offer_sent', ['metadata' => [
                    'lista_espera_id' => $oferta->lista_espera_id, 'oferta_id' => $oferta->id,
                ]]);

                return $oferta;
            }

            // Pediu para sair entre a decisão e o envio: pula para o próximo.
            $this->encerrar($oferta, ListaEsperaOferta::SEM_ENVIO);
        }
    }

    /** Ofertas já feitas para esta vaga (mesmo profissional e início). */
    private function vagasDoMesmoHorario(int $tenantId, int $profissionalId, Carbon $inicio)
    {
        return ListaEsperaOferta::where('tenant_id', $tenantId)
            ->where('profissional_id', $profissionalId)
            ->where('vaga_inicio', $inicio->format('Y-m-d H:i:s'))
            ->get(['id', 'lista_espera_id', 'status']);
    }

    /**
     * Fila de quem serve para a vaga, em ordem de entrada.
     *
     * @param  list<int>  $jaOferecidas
     * @return Collection<int, ListaEspera>
     */
    private function candidatos(Agendamento $cancelado, Carbon $inicio, int $duracao, array $jaOferecidas)
    {
        $tenant = $cancelado->tenant;
        $dia = $inicio->format('Y-m-d');
        $hora = $inicio->format('H:i:s');
        $telefoneDeQuemCancelou = Telefone::variantes((string) $cancelado->cliente_telefone);
        $servicosDaVaga = $this->catalogo->idsDoAgendamento($cancelado);

        return ListaEspera::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', ListaEspera::STATUS_AGUARDANDO)
            ->whereNotIn('id', $jaOferecidas)
            ->where(fn (Builder $q) => $q->whereNull('profissional_id')->orWhere('profissional_id', $cancelado->profissional_id))
            ->where(fn (Builder $q) => $q->whereNull('data_inicial')->orWhere('data_inicial', '<=', $dia))
            ->where(fn (Builder $q) => $q->whereNull('data_final')->orWhere('data_final', '>=', $dia))
            ->where(fn (Builder $q) => $q->whereNull('hora_inicio')->orWhere('hora_inicio', '<=', $hora))
            ->where(fn (Builder $q) => $q->whereNull('hora_fim')->orWhere('hora_fim', '>=', $hora))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            // Quem acabou de cancelar este horário não é avisado dele.
            ->reject(fn (ListaEspera $e) => array_intersect(Telefone::variantes($e->cliente_telefone), $telefoneDeQuemCancelou) !== [])
            ->filter(fn (ListaEspera $e) => $this->servicoServe($e, $cancelado, $servicosDaVaga, $duracao))
            ->values();
    }

    /** O serviço pedido cabe na vaga e o profissional o faz? Sem serviço pedido, vale o do horário cancelado. */
    private function servicoServe(ListaEspera $entrada, Agendamento $cancelado, array $servicosDaVaga, int $duracao): bool
    {
        if (! $entrada->servico_id) {
            return true;
        }
        if (in_array($entrada->servico_id, $servicosDaVaga, true)) {
            return true;
        }

        try {
            $profissional = $cancelado->profissional;
            if ($this->catalogo->naoAtendidos($profissional, [$entrada->servico_id])->isNotEmpty()) {
                return false;
            }

            return $this->catalogo->montar($cancelado->tenant, [$entrada->servico_id], $profissional)['duracao_minutos'] <= $duracao;
        } catch (\InvalidArgumentException) {
            return false; // serviço removido
        }
    }

    private function textoDaOferta(ListaEsperaOferta $oferta, Agendamento $cancelado, Tenant $tenant): string
    {
        $entrada = $oferta->listaEspera;
        $nome = trim(explode(' ', trim($entrada->cliente_nome))[0]);
        $ate = $oferta->expira_em->copy()->setTimezone($tenant->resolvedTimezone())->format('H:i');
        $minutos = max(1, (int) round(now()->diffInMinutes($oferta->expira_em)));

        return "Oi, {$nome}! 🎉 Abriu uma vaga na {$tenant->nome}:\n\n"
            .'*'.$this->descreverVaga($oferta, $cancelado, $tenant)."*\n\n"
            ."Quer ficar com ela? Responda *SIM* em até {$minutos} minutos (até as {$ate}) e o horário é seu. "
            .'Se não puder, responda *NÃO* que eu ofereço para a próxima pessoa.'
            ."\n\nQuem responder primeiro fica com o horário.";
    }

    /** "amanhã às 15:00 com Asafe". */
    private function descreverVaga(ListaEsperaOferta $oferta, ?Agendamento $cancelado, Tenant $tenant): string
    {
        $inicio = $oferta->vagaInicio($tenant)->locale('pt_BR');
        $hoje = Carbon::now($tenant->resolvedTimezone());
        $dia = match (true) {
            $inicio->isSameDay($hoje) => 'hoje',
            $inicio->isSameDay($hoje->copy()->addDay()) => 'amanhã',
            default => $inicio->translatedFormat('l, d/m'),
        };
        $profissional = $oferta->profissional?->nome;

        return "{$dia} às {$inicio->format('H:i')}".($profissional ? " com {$profissional}" : '');
    }

    private function tenantPodeEnviar(?Tenant $tenant): bool
    {
        return $tenant
            && $tenant->ativo
            && $tenant->whatsapp_conectado
            && $tenant->evolution_instance
            && in_array($tenant->subscription_status, ['trial', 'active'], true);
    }

    // ── Fim da oferta ──────────────────────────────────────────────────────

    /** Encerra a oferta e devolve a pessoa à fila (ela continua esperando outros horários). */
    private function encerrar(ListaEsperaOferta $oferta, string $status): void
    {
        $oferta->update(['status' => $status, 'respondida_em' => now()]);
        ListaEspera::whereKey($oferta->lista_espera_id)
            ->where('status', ListaEspera::STATUS_OFERECIDO)
            ->update(['status' => ListaEspera::STATUS_AGUARDANDO]);
    }

    /**
     * Expira a oferta se o prazo acabou e oferece a vaga à próxima pessoa.
     * Idempotente: uma oferta que já foi respondida não muda.
     */
    public function expirar(int $ofertaId): void
    {
        $expirou = DB::transaction(function () use ($ofertaId): ?ListaEsperaOferta {
            $oferta = ListaEsperaOferta::lockForUpdate()->find($ofertaId);
            if (! $oferta || $oferta->status !== ListaEsperaOferta::PENDENTE || ! $oferta->venceu()) {
                return null;
            }
            $this->encerrar($oferta, ListaEsperaOferta::EXPIRADA);

            return $oferta;
        });

        if ($expirou) {
            OperationalEvent::record($expirou->tenant_id, 'waitlist_offer_expired', ['metadata' => ['oferta_id' => $expirou->id]]);
            $this->ofertarProxima($expirou);
        }
    }

    private function ofertarProxima(ListaEsperaOferta $oferta): void
    {
        $cancelado = $oferta->agendamentoCancelado()->with('tenant')->first();
        if ($cancelado) {
            $this->ofertarVaga($cancelado);
        }
    }

    /** O dono tirou a pessoa da lista: a oferta aberta dela passa para a próxima. */
    public function remover(ListaEspera $entrada): void
    {
        $aberta = DB::transaction(function () use ($entrada): ?ListaEsperaOferta {
            $aberta = ListaEsperaOferta::where('lista_espera_id', $entrada->id)
                ->where('status', ListaEsperaOferta::PENDENTE)
                ->lockForUpdate()
                ->first();
            $aberta?->update(['status' => ListaEsperaOferta::RECUSADA, 'respondida_em' => now()]);
            $entrada->update(['status' => ListaEspera::STATUS_CANCELADO]);

            return $aberta;
        });

        if ($aberta) {
            $this->ofertarProxima($aberta);
        }
    }

    /** Marca como expirado quem só queria um período que já passou (fuso de cada estabelecimento). */
    public function expirarPeriodosVencidos(): int
    {
        $total = 0;
        ListaEspera::query()
            ->where('status', ListaEspera::STATUS_AGUARDANDO)
            ->whereNotNull('data_final')
            ->where('data_final', '<', now()->addDay()->format('Y-m-d'))
            ->with('tenant')
            ->get()
            ->each(function (ListaEspera $entrada) use (&$total) {
                if ($entrada->data_final->format('Y-m-d') < Carbon::now($entrada->tenant->resolvedTimezone())->format('Y-m-d')) {
                    $entrada->update(['status' => ListaEspera::STATUS_EXPIRADO]);
                    $total++;
                }
            });

        return $total;
    }

    // ── Resposta do cliente ────────────────────────────────────────────────

    /**
     * Chamado na entrada da mensagem, antes do bot. Retorna true quando a
     * mensagem era a resposta a uma oferta da lista de espera e já foi
     * respondida. Mensagem ambígua, ou conversa em que o bot/equipe falou
     * depois da oferta, segue para os outros tratamentos e para o bot.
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

        $oferta = $this->ofertaDaConversa($tenant, $conversa);
        if (! $oferta || $this->conversaContinuouDepoisDaOferta($conversa, $oferta)) {
            return false;
        }

        $encerrada = $oferta->status !== ListaEsperaOferta::PENDENTE || $oferta->venceu();
        if ($encerrada && $this->confirmacoes->aguardandoConfirmacao($tenant, $conversa)->isNotEmpty()) {
            // O SIM provavelmente é do lembrete de um horário que o cliente já tem.
            return false;
        }

        $resposta = $intencao === IntencaoService::CONFIRMAR
            ? $this->aceitar($tenant, $oferta)
            : $this->recusar($tenant, $oferta);
        if ($resposta === null) {
            return false;
        }
        if ($resposta === '') {
            return true;
        }

        $this->outboundMessages->queueConversationMessage(
            $tenant,
            $conversa,
            'bot',
            $resposta,
            $conversa->telefone_cliente,
            'waitlist_offer_reply',
        );

        return true;
    }

    /** A oferta pendente da pessoa desta conversa; sem ela, a última encerrada há pouco. */
    private function ofertaDaConversa(Tenant $tenant, Conversa $conversa): ?ListaEsperaOferta
    {
        $telefones = Telefone::variantes((string) $conversa->telefone_cliente);
        $base = fn () => ListaEsperaOferta::query()
            ->where('tenant_id', $tenant->id)
            ->whereHas('listaEspera', fn (Builder $q) => $q->where('tenant_id', $tenant->id)->whereIn('cliente_telefone', $telefones))
            ->with(['listaEspera', 'profissional'])
            ->latest('id');

        return $base()->where('status', ListaEsperaOferta::PENDENTE)->first()
            ?? $base()
                ->whereIn('status', [ListaEsperaOferta::EXPIRADA, ListaEsperaOferta::PERDIDA])
                ->where('enviada_em', '>', now()->subHours(self::HORAS_PARA_AVISAR_OFERTA_ENCERRADA))
                ->first();
    }

    private function conversaContinuouDepoisDaOferta(Conversa $conversa, ListaEsperaOferta $oferta): bool
    {
        return $oferta->enviada_em !== null && $conversa->mensagens()
            ->where('remetente', '!=', 'cliente')
            ->where('enviada_em', '>', $oferta->enviada_em)
            ->exists();
    }

    /** SIM: quem chega primeiro, com a oferta valendo e a vaga livre, fica com o horário. */
    private function aceitar(Tenant $tenant, ListaEsperaOferta $oferta): ?string
    {
        $resultado = DB::transaction(function () use ($tenant, $oferta): array {
            $atual = ListaEsperaOferta::lockForUpdate()->find($oferta->id);
            $entrada = ListaEspera::lockForUpdate()->find($atual->lista_espera_id);

            if ($atual->status === ListaEsperaOferta::ACEITA) {
                return ['ja_aceita']; // SIM repetido
            }
            if ($atual->status !== ListaEsperaOferta::PENDENTE) {
                return ['encerrada'];
            }
            if ($atual->venceu()) {
                $this->encerrar($atual, ListaEsperaOferta::EXPIRADA);

                return ['encerrada', $atual];
            }

            $cancelado = $atual->agendamentoCancelado;
            $inicio = $atual->vagaInicio($tenant);
            $servicoIds = $entrada->servico_id ? [$entrada->servico_id] : ($cancelado ? $this->catalogo->idsDoAgendamento($cancelado) : []);

            try {
                $agendamento = $this->agendamentos->criarAgendamentoV2($tenant, [
                    'cliente_id' => $entrada->cliente_id ?? $this->clienteDoTelefone($tenant, $entrada->cliente_telefone),
                    'cliente_nome' => $entrada->cliente_nome,
                    'cliente_telefone' => $entrada->cliente_telefone,
                    'profissional_id' => $atual->profissional_id,
                    'servico_ids' => $servicoIds,
                    'duracao_minutos' => $atual->vaga_duracao_minutos,
                    'data' => $inicio->format('Y-m-d'),
                    'horario' => $inicio->format('H:i'),
                    'origem' => 'lista_espera',
                ]);
            } catch (HorarioIndisponivelException $e) {
                // Outro caminho (painel, bot, página pública) ocupou o horário antes.
                $this->encerrar($atual, ListaEsperaOferta::PERDIDA);

                return ['perdida', $atual];
            }

            $agendamento->update(['status' => 'confirmado', 'confirmed_by_client_at' => now()]);
            $atual->update(['status' => ListaEsperaOferta::ACEITA, 'respondida_em' => now()]);
            $entrada->update(['status' => ListaEspera::STATUS_ATENDIDO, 'agendamento_id' => $agendamento->id]);

            return ['aceita', $atual, $agendamento];
        });

        switch ($resultado[0]) {
            case 'ja_aceita':
                return ''; // SIM repetido: já respondido, não vira conversa com o bot
            case 'aceita':
                $agendamento = $resultado[2]->setRelation('tenant', $tenant)->load(['profissional', 'servico', 'itensServico']);
                OperationalEvent::record($tenant->id, 'waitlist_offer_accepted', ['metadata' => [
                    'oferta_id' => $resultado[1]->id, 'agendamento_id' => $agendamento->id,
                ]]);

                return "Fechado! ✅ O horário é seu:\n*".ConfirmacaoPresencaService::quando($agendamento).'*'
                    .collect([
                        $agendamento->descricaoServicos(),
                        $agendamento->profissional?->nome ? 'com '.$agendamento->profissional->nome : null,
                    ])->filter()->prepend('')->join(' ')
                    ."\n\nTe esperamos!";
            case 'perdida':
                return 'Poxa, esse horário acabou de ser ocupado por outra pessoa. 😕 '
                    .'Você continua na lista de espera e eu aviso assim que abrir outro que sirva para você.';
            default:
                if (isset($resultado[1])) {
                    $this->ofertarProxima($resultado[1]); // expirou agora: a vez passa para o próximo
                }

                return 'Esse horário não está mais disponível: o prazo para responder terminou e ele foi oferecido para a próxima pessoa da lista. '
                    .'Você continua na lista de espera e eu aviso quando abrir outro horário que sirva para você.';
        }
    }

    /** NÃO: a vaga passa para o próximo; a pessoa continua na lista para outros horários. */
    private function recusar(Tenant $tenant, ListaEsperaOferta $oferta): ?string
    {
        $recusou = DB::transaction(function () use ($oferta): bool {
            $atual = ListaEsperaOferta::lockForUpdate()->find($oferta->id);
            if ($atual->status !== ListaEsperaOferta::PENDENTE || $atual->venceu()) {
                return false;
            }
            $this->encerrar($atual, ListaEsperaOferta::RECUSADA);

            return true;
        });
        if (! $recusou) {
            // Prazo já acabou ou vaga já resolvida: o "não" não precisa de resposta própria.
            $this->expirar($oferta->id);

            return null;
        }

        OperationalEvent::record($tenant->id, 'waitlist_offer_declined', ['metadata' => ['oferta_id' => $oferta->id]]);
        $this->ofertarProxima($oferta);

        return 'Tudo bem! Passei esse horário para a próxima pessoa. Você continua na lista de espera e aviso quando abrir outro que sirva para você.';
    }

    private function clienteDoTelefone(Tenant $tenant, string $telefone): ?int
    {
        return Cliente::where('tenant_id', $tenant->id)
            ->whereIn('telefone', Telefone::variantes($telefone))
            ->value('id');
    }
}
