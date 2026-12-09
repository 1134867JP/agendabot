<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Agendamento;
use App\Models\Conversa;
use App\Models\OperationalEvent;
use App\Services\AvaliacaoService;
use App\Services\MetricasRetornoService;
use App\Support\TenantAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function index(Request $request, MetricasRetornoService $metricasRetorno, AvaliacaoService $avaliacoes): Response|RedirectResponse
    {
        $tenant = app('tenant');
        if (! $tenant->possuiRelatoriosAvancados()) {
            return redirect()->route('tenant.dashboard')
                ->with('erro', 'Os relatórios avançados estão disponíveis nos planos Pro e Business.');
        }

        $dias = in_array((int) $request->integer('dias', 30), [7, 30, 90], true)
            ? (int) $request->integer('dias', 30)
            : 30;

        $fim = now()->endOfDay();
        $inicio = now()->subDays($dias - 1)->startOfDay();
        $fimAnterior = $inicio->copy()->subSecond();
        $inicioAnterior = $fimAnterior->copy()->subDays($dias - 1)->startOfDay();

        $noPeriodo = fn ($query, $de, $ate) => $query->where(
            fn ($q) => $q
                ->where(fn ($q2) => $q2->whereNotNull('data_hora')->whereBetween('data_hora', [$de, $ate]))
                ->orWhere(fn ($q2) => $q2->whereNull('data_hora')->whereBetween('inicio', [$de, $ate]))
        );

        $base = Agendamento::where('tenant_id', $tenant->id)->where('status', '!=', 'cancelado');
        $atual = $noPeriodo(clone $base, $inicio, $fim);
        $anterior = $noPeriodo(clone $base, $inicioAnterior, $fimAnterior);

        $total = (clone $atual)->count();
        $totalAnterior = (clone $anterior)->count();
        $receita = (float) (clone $atual)->sum('valor_total');
        $receitaAnterior = (float) (clone $anterior)->sum('valor_total');

        // A conversa de um cliente é reaproveitada a cada contato, então contar
        // conversas criadas subestima quem voltou. Conta-se quem escreveu no
        // período e, desses, quem saiu com horário marcado pelo bot (≤ 100%).
        $clientesQueEscreveram = fn ($de, $ate) => Conversa::where('conversas.tenant_id', $tenant->id)
            ->whereHas('mensagens', fn ($q) => $q->where('remetente', 'cliente')->whereBetween('created_at', [$de, $ate]))
            ->pluck('cliente_id')
            ->filter()
            ->unique();
        $converteram = fn ($clientes, $de, $ate) => Agendamento::where('tenant_id', $tenant->id)
            ->where('status', '!=', 'cancelado')
            ->whereIn('origem', ['whatsapp', 'bot'])
            ->whereBetween('created_at', [$de, $ate])
            ->whereIn('cliente_id', $clientes)
            ->distinct()
            ->count('cliente_id');

        $clientesAtual = $clientesQueEscreveram($inicio, $fim);
        $clientesAnterior = $clientesQueEscreveram($inicioAnterior, $fimAnterior);
        $conversas = $clientesAtual->count();
        $conversasAnterior = $clientesAnterior->count();

        $taxaConversao = $conversas > 0 ? round($converteram($clientesAtual, $inicio, $fim) / $conversas * 100, 1) : 0;
        $taxaConversaoAnterior = $conversasAnterior > 0 ? round($converteram($clientesAnterior, $inicioAnterior, $fimAnterior) / $conversasAnterior * 100, 1) : 0;

        $tempoResposta = (int) round((float) OperationalEvent::where('tenant_id', $tenant->id)
            ->where('type', 'bot_response')
            ->whereBetween('created_at', [$inicio, $fim])
            ->avg('duration_ms'));

        $receitaBot = (float) (clone $atual)->whereIn('origem', ['whatsapp', 'bot'])->sum('valor_total');

        $porDiaRaw = ($tenant->modo_bot ?? 'agendamento') === 'triagem'
            ? Conversa::where('tenant_id', $tenant->id)
                ->whereBetween('created_at', [$inicio, $fim])
                ->selectRaw('DATE(created_at) as dia, COUNT(*) as total')
                ->groupBy('dia')
                ->orderBy('dia')
                ->pluck('total', 'dia')
            : (clone $atual)
                ->selectRaw('DATE(COALESCE(data_hora, inicio)) as dia, COUNT(*) as total')
                ->groupBy('dia')
                ->orderBy('dia')
                ->pluck('total', 'dia');

        $porDia = collect(range($dias - 1, 0))->map(fn ($i) => [
            'data' => now()->subDays($i)->format('Y-m-d'),
            'label' => now()->subDays($i)->format('d/M'),
            'total' => (int) ($porDiaRaw[now()->subDays($i)->format('Y-m-d')] ?? 0),
        ])->values();

        $topServicos = (clone $atual)
            ->whereNotNull('servico_id')
            ->with('servico:id,nome')
            ->selectRaw('servico_id, COUNT(*) as total')
            ->groupBy('servico_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($appointment) => [
                'nome' => $appointment->servico?->nome ?? 'Sem nome',
                'total' => (int) $appointment->total,
            ]);

        $picoHorario = (clone $atual)
            ->selectRaw('EXTRACT(HOUR FROM COALESCE(data_hora, inicio))::int as hora, COUNT(*) as total')
            ->groupBy('hora')
            ->orderByDesc('total')
            ->limit(3)
            ->get()
            ->map(fn ($row) => [
                'nome' => sprintf('%02d:00', $row->hora),
                'total' => (int) $row->total,
            ]);

        $variacao = function (float $valor, float $anterior): float {
            if ($anterior == 0.0) {
                return $valor > 0 ? 100 : 0;
            }

            return round((($valor - $anterior) / abs($anterior)) * 100, 1);
        };

        return Inertia::render('Tenant/Analytics', [
            'modo' => $tenant->modo_bot ?? 'agendamento',
            'filtros' => ['dias' => $dias],
            'periodo' => [
                'inicio' => $inicio->toDateString(),
                'fim' => $fim->toDateString(),
            ],
            'stats' => [
                'total_mes' => $total,
                'receita_mes' => $receita,
                'conversas_mes' => $conversas,
                'taxa_conversao' => $taxaConversao,
                'tempo_resposta_ms' => $tempoResposta,
                'receita_bot' => $receitaBot,
            ],
            'comparacao' => [
                'agendamentos' => $variacao($total, $totalAnterior),
                'receita' => $variacao($receita, $receitaAnterior),
                'conversas' => $variacao($conversas, $conversasAnterior),
                'conversao' => round($taxaConversao - $taxaConversaoAnterior, 1),
            ],
            'por_dia' => $porDia,
            'top_servicos' => $topServicos,
            'pico_horario' => $picoHorario,
            'avaliacoes' => ($tenant->modo_bot ?? 'agendamento') === 'agendamento'
                ? $avaliacoes->resumo($tenant, $inicio, $fim, TenantAccess::profissionalId($tenant))
                : null,
            'avaliacoesAtivas' => $tenant->avaliacaoConfig()['ativo'],
            'retorno' => ($tenant->modo_bot ?? 'agendamento') === 'agendamento'
                ? $metricasRetorno->calcular($tenant, $request->user())
                : null,
        ]);
    }
}
