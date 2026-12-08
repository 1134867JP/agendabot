<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Jobs\EnviarLembretesJob;
use App\Models\Agendamento;
use App\Models\CobrancaBot;
use App\Models\Conversa;
use App\Models\Tenant;
use App\Services\CobrancaBotService;
use App\Services\ConfirmacaoPresencaService;
use App\Services\MetricasRetornoService;
use App\Support\TenantAccess;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(MetricasRetornoService $metricasRetorno, ConfirmacaoPresencaService $confirmacoes): Response
    {
        $tenant = app('tenant');
        $modoAgendamento = ($tenant->modo_bot ?? 'agendamento') === 'agendamento';

        $profissionalAtivo = $tenant->profissionais()->where('ativo', true)->first();
        $recursoComHorario = $tenant->recursos()->where('ativo', true)
            ->whereHas('horariosFuncionamento')
            ->exists();

        $setupCompleto = [
            'profissionais' => $tenant->profissionais()->where('ativo', true)->exists(),
            'servicos' => $tenant->servicos()->where('ativo', true)->exists(),
            'recursos' => $tenant->recursos()->where('ativo', true)->exists(),
            'whatsapp' => (bool) $tenant->whatsapp_conectado,
            'bot_config' => ! empty($tenant->ramo_negocio),
            'horario' => ($profissionalAtivo && $profissionalAtivo->horarios()->exists())
                || $recursoComHorario,
        ];

        $agendamentos = TenantAccess::scopeAgendamentos(Agendamento::where('tenant_id', $tenant->id), $tenant);
        $conversas = TenantAccess::scopeConversas(Conversa::where('tenant_id', $tenant->id), $tenant);

        $aguardandoHumano = (clone $conversas)
            ->where('status_v2', 'aguardando_humano')
            ->count();

        $conversasNaoLidas = (clone $conversas)
            ->whereNotNull('ultima_mensagem_em')
            ->where(function ($query) {
                $query->whereNull('ultima_leitura_em')
                    ->orWhereColumn('ultima_mensagem_em', '>', 'ultima_leitura_em');
            })
            ->count();

        $depositosPendentes = $modoAgendamento
            ? (clone $agendamentos)
                ->where('inicio', '>=', now())
                ->where('deposit_status', 'pending')
                ->count()
            : 0;

        $semConfirmacao = $modoAgendamento
            ? $confirmacoes->semConfirmacaoHoje($agendamentos, $tenant)
            : collect();

        $pendencias = collect();

        if (! $tenant->whatsapp_conectado) {
            $pendencias->push([
                'id' => 'whatsapp',
                'tone' => 'danger',
                'title' => 'WhatsApp desconectado',
                'description' => 'O atendimento automático está interrompido.',
                'action' => 'Reconectar',
                'href' => route('tenant.whatsapp'),
            ]);
        }

        if ($aguardandoHumano > 0) {
            $pendencias->push([
                'id' => 'handoff',
                'tone' => 'warning',
                'title' => "{$aguardandoHumano} conversa".($aguardandoHumano === 1 ? '' : 's').' aguardando atendimento',
                'description' => 'O bot transferiu estes clientes para sua equipe.',
                'action' => 'Atender agora',
                'href' => route('tenant.conversas.index', ['status_v2' => 'aguardando_humano']),
            ]);
        } elseif ($conversasNaoLidas > 0) {
            $pendencias->push([
                'id' => 'unread',
                'tone' => 'neutral',
                'title' => "{$conversasNaoLidas} conversa".($conversasNaoLidas === 1 ? '' : 's').' não lida'.($conversasNaoLidas === 1 ? '' : 's'),
                'description' => 'Existem novas mensagens desde sua última leitura.',
                'action' => 'Ver conversas',
                'href' => route('tenant.conversas.index'),
            ]);
        }

        if ($semConfirmacao->isNotEmpty()) {
            $total = $semConfirmacao->count();
            $pendencias->push([
                'id' => 'sem-confirmacao',
                'tone' => 'warning',
                'title' => $total === 1
                    ? '1 cliente não confirmou o horário de hoje'
                    : "{$total} clientes não confirmaram os horários de hoje",
                'description' => 'Receberam o lembrete e não responderam. Vale chamar no WhatsApp.',
                'action' => 'Ver horários',
                'href' => route('tenant.dashboard').'#atendimentos-de-hoje',
            ]);
        }

        if ($depositosPendentes > 0) {
            $pendencias->push([
                'id' => 'deposits',
                'tone' => 'warning',
                'title' => $depositosPendentes === 1 ? '1 sinal pendente' : "{$depositosPendentes} sinais pendentes",
                'description' => 'Confira os pagamentos antes dos próximos atendimentos.',
                'action' => 'Revisar reservas',
                'href' => route('tenant.agendamentos.index'),
            ]);
        }

        // Cobrança da taxa do bot é assunto do dono: só administradores a veem.
        $cobrancasBot = app(CobrancaBotService::class);
        $veCobranca = TenantAccess::papel($tenant) === 'admin';
        $estimativaBot = $veCobranca
            ? $cobrancasBot->estimativaMesAtual($tenant)
            : ['periodo' => $cobrancasBot->periodoAtual($tenant), 'quantidade' => 0, 'taxa' => 0.0, 'valor' => 0.0];
        [$inicioMesBot, $fimMesBot] = $cobrancasBot->intervalo($tenant, $estimativaBot['periodo']);

        return Inertia::render('Tenant/Dashboard', [
            'tenant' => $tenant,
            'stats' => [
                'agendamentos_hoje' => (clone $agendamentos)
                    ->whereDate('inicio', today())
                    ->whereIn('status', ['confirmado', 'agendado'])
                    ->count(),
                'agendamentos_semana' => (clone $agendamentos)
                    ->whereBetween('inicio', [now()->startOfWeek(), now()->endOfWeek()])
                    ->whereIn('status', ['confirmado', 'agendado'])
                    ->count(),
                'receita_mes' => (clone $agendamentos)
                    ->whereMonth('inicio', now()->month)
                    ->whereYear('inicio', now()->year)
                    ->where('status', '!=', 'cancelado')
                    ->sum('valor_total'),
                'whatsapp_conectado' => (bool) $tenant->whatsapp_conectado,
                'bot_agendamentos_mes' => (clone $agendamentos)
                    ->whereIn('origem', Agendamento::ORIGENS_BOT)
                    ->where('status', '!=', 'cancelado')
                    ->where('created_at', '>=', $inicioMesBot)
                    ->where('created_at', '<', $fimMesBot)
                    ->count(),
                'bot_taxa' => $estimativaBot['taxa'],
                'bot_estimativa' => $estimativaBot['valor'],
                'bot_estimativa_agendamentos' => $estimativaBot['quantidade'],
                'conversas_aguardando' => $aguardandoHumano,
                'conversas_nao_lidas' => $conversasNaoLidas,
                'clientes_total' => TenantAccess::scopeClientes($tenant->clientes(), $tenant)->count(),
            ],
            'pendencias' => $pendencias->values(),
            'ultima_cobranca_bot' => $veCobranca && Schema::hasTable('cobrancas_bot')
                ? CobrancaBot::where('tenant_id', $tenant->id)
                    ->orderByDesc('periodo')
                    ->first(['periodo', 'quantidade_agendamentos', 'valor_total', 'status'])
                : null,
            'agenda_hoje' => $modoAgendamento
                ? $this->agendaDeHoje($agendamentos, $tenant, $confirmacoes, $semConfirmacao->pluck('id')->all())
                : [],
            'setup_completo' => $setupCompleto,
            // Link pronto para o dono divulgar: só aparece quando a página aceita agendamentos.
            'divulgacao' => $this->divulgacao($tenant),
            // Faltas, confirmações e horários reaproveitados do mês (escopo da equipe).
            'metricas_retorno' => $modoAgendamento ? $metricasRetorno->calcular($tenant) : null,
            'pode_ver_desempenho' => TenantAccess::papel($tenant) === 'admin',
        ]);
    }

    /**
     * Atendimentos do dia no fuso do estabelecimento (exceto cancelados), em
     * ordem de horário, já no formato que a tela "Hoje" exibe.
     *
     * `inicio` é timestamptz (instante absoluto); `data_hora` guarda o horário
     * de parede do estabelecimento. Cada coluna é comparada no seu formato.
     */
    private function agendaDeHoje($agendamentos, $tenant, ConfirmacaoPresencaService $confirmacoes, array $semConfirmacaoIds): array
    {
        $tz = $tenant->resolvedTimezone();
        $inicioDia = Carbon::now($tz)->startOfDay();
        $fimDia = $inicioDia->copy()->endOfDay();

        $lista = (clone $agendamentos)
            ->with(['profissional', 'recurso', 'servico', 'itensServico'])
            ->where('status', '!=', 'cancelado')
            ->where(fn ($q) => $q
                ->whereBetween('data_hora', [$inicioDia->format('Y-m-d H:i:s'), $fimDia->format('Y-m-d H:i:s')])
                ->orWhere(fn ($q2) => $q2
                    ->whereNull('data_hora')
                    ->whereBetween('inicio', [$inicioDia->copy()->utc(), $fimDia->copy()->utc()])))
            ->get();
        $naoRecebeLembretes = $confirmacoes->quemNaoRecebeLembretes($tenant, $lista);

        return $lista
            ->map(function (Agendamento $agendamento) use ($tz, $tenant, $naoRecebeLembretes, $semConfirmacaoIds) {
                $agendamento->setRelation('tenant', $tenant);
                $inicio = EnviarLembretesJob::inicioNoFuso($agendamento);
                $duracao = $agendamento->duracao_minutos
                    ?? ($agendamento->inicio && $agendamento->fim
                        ? (int) Carbon::parse($agendamento->inicio)->diffInMinutes(Carbon::parse($agendamento->fim))
                        : 30);

                return [
                    'id' => $agendamento->id,
                    'hora_inicio' => $inicio->format('H:i'),
                    'hora_fim' => $inicio->copy()->addMinutes($duracao)->format('H:i'),
                    'ja_comecou' => $inicio->lte(Carbon::now($tz)),
                    'ja_passou' => $inicio->copy()->addMinutes($duracao)->lt(Carbon::now($tz)),
                    'cliente_nome' => $agendamento->cliente_nome,
                    'cliente_telefone' => $agendamento->cliente_telefone,
                    'servico' => $agendamento->descricaoServicos() ?? $agendamento->recurso?->nome,
                    'profissional' => $agendamento->profissional?->nome,
                    'valor_total' => $agendamento->valor_total,
                    'status' => $agendamento->status,
                    'no_show' => (bool) $agendamento->no_show,
                    'confirmacao' => $this->situacaoConfirmacao($agendamento, $naoRecebeLembretes, $semConfirmacaoIds),
                ];
            })
            ->sortBy('hora_inicio')
            ->values()
            ->all();
    }

    /**
     * Selo de confirmação na linha do atendimento:
     * confirmou | avisou_que_nao_vem | nao_recebe_lembretes | sem_confirmacao | null.
     */
    private function situacaoConfirmacao(Agendamento $agendamento, callable $naoRecebeLembretes, array $semConfirmacaoIds): ?string
    {
        return match (true) {
            $agendamento->confirmed_by_client_at !== null => 'confirmou',
            $agendamento->recusado_pelo_cliente_em !== null => 'avisou_que_nao_vem',
            in_array($agendamento->status, ['concluido'], true) => null,
            $naoRecebeLembretes($agendamento) => 'nao_recebe_lembretes',
            in_array($agendamento->id, $semConfirmacaoIds, true) => 'sem_confirmacao',
            default => null,
        };
    }

    /** @return array{url: string}|null */
    private function divulgacao(Tenant $tenant): ?array
    {
        $pronta = $tenant->paginaPublicaDisponivel()
            && $tenant->profissionais()->where('ativo', true)->whereHas('horarios')->exists()
            && $tenant->servicos()->where('ativo', true)->exists();

        return $pronta ? ['url' => route('publico.show', ['slug' => $tenant->slug])] : null;
    }
}
