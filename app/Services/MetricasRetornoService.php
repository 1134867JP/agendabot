<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantAccess;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Métricas de retorno do mês corrente (fuso do estabelecimento), com o mês
 * anterior para comparação: faltas, confirmação pelo cliente, cancelamentos
 * com/sem antecedência, horários reaproveitados e receita recuperada.
 *
 * Tudo é agregado no PostgreSQL (3 consultas, sem carregar agendamentos em
 * PHP) e respeita o escopo da equipe: quem tem papel "profissional" vê só os
 * próprios atendimentos, como no resto do painel.
 *
 * Horário do atendimento: `data_hora` guarda o horário de parede do
 * estabelecimento; agendamentos só com `inicio` (timestamptz gravado sem
 * offset, no fuso da conexão) são relidos como horário de parede com
 * `inicio::timestamp`, o mesmo que EnviarLembretesJob::inicioNoFuso faz.
 */
class MetricasRetornoService
{
    /**
     * @return array{
     *     mes: array{inicio: string, rotulo: string, rotulo_anterior: string},
     *     faltas: array{taxa: ?float, quantidade: int, base: int, taxa_anterior: ?float},
     *     confirmacao: array{taxa: ?float, quantidade: int, base: int, taxa_anterior: ?float},
     *     cancelamentos: array{horas_regra: int, total: int, com_antecedencia: int, em_cima_da_hora: int, sem_registro: int, taxa_em_cima_da_hora: ?float, taxa_em_cima_da_hora_anterior: ?float},
     *     reaproveitados: array{quantidade: ?int, cancelados: int, quantidade_anterior: ?int},
     *     receita_recuperada: array{valor: ?float, valor_anterior: ?float},
     * }
     */
    public function calcular(Tenant $tenant, ?User $user = null, ?CarbonInterface $agora = null): array
    {
        $tz = $tenant->resolvedTimezone();
        $agora = Carbon::instance($agora ?? Carbon::now())->setTimezone($tz);
        $inicioMes = $agora->copy()->startOfMonth();
        $inicioAnterior = $inicioMes->copy()->subMonthNoOverflow();
        $fimMes = $inicioMes->copy()->addMonthNoOverflow();
        $profissionalId = TenantAccess::profissionalId($tenant, $user);
        $horasRegra = $tenant->horasAntecedenciaCancelamento();

        $periodo = [
            'tenant_id' => $tenant->id,
            'profissional_id' => $profissionalId,
            'tz' => $tz,
            'inicio_anterior' => $inicioAnterior,
            'inicio_mes' => $inicioMes,
            'fim_mes' => $fimMes,
        ];

        $resumo = $this->resumoPorMes($periodo, $agora, $horasRegra);
        $reaproveitados = $this->horariosReaproveitados($periodo);
        $receita = $this->receitaRecuperada($periodo);

        $atual = $resumo['atual'];
        $anterior = $resumo['anterior'];
        $conhecidos = fn (array $r) => $r['cancelados_com_antecedencia'] + $r['cancelados_em_cima'];

        return [
            'mes' => [
                'inicio' => $inicioMes->toDateString(),
                'rotulo' => $inicioMes->copy()->locale('pt_BR')->translatedFormat('F \d\e Y'),
                'rotulo_anterior' => $inicioAnterior->copy()->locale('pt_BR')->translatedFormat('F'),
            ],
            'faltas' => [
                'taxa' => self::taxa($atual['faltas'], $atual['atendimentos_passados']),
                'quantidade' => $atual['faltas'],
                'base' => $atual['atendimentos_passados'],
                'taxa_anterior' => self::taxa($anterior['faltas'], $anterior['atendimentos_passados']),
            ],
            'confirmacao' => [
                'taxa' => self::taxa($atual['confirmados'], $atual['lembretes']),
                'quantidade' => $atual['confirmados'],
                'base' => $atual['lembretes'],
                'taxa_anterior' => self::taxa($anterior['confirmados'], $anterior['lembretes']),
            ],
            'cancelamentos' => [
                'horas_regra' => $horasRegra,
                'total' => $atual['cancelados'],
                'com_antecedencia' => $atual['cancelados_com_antecedencia'],
                'em_cima_da_hora' => $atual['cancelados_em_cima'],
                'sem_registro' => $atual['cancelados'] - $conhecidos($atual),
                'taxa_em_cima_da_hora' => self::taxa($atual['cancelados_em_cima'], $conhecidos($atual)),
                'taxa_em_cima_da_hora_anterior' => self::taxa($anterior['cancelados_em_cima'], $conhecidos($anterior)),
            ],
            'reaproveitados' => [
                'quantidade' => $atual['cancelados'] > 0 ? $reaproveitados['atual'] : null,
                'cancelados' => $atual['cancelados'],
                'quantidade_anterior' => $anterior['cancelados'] > 0 ? $reaproveitados['anterior'] : null,
            ],
            'receita_recuperada' => [
                'valor' => $atual['cancelados'] > 0 ? $receita['atual'] : null,
                'valor_anterior' => $anterior['cancelados'] > 0 ? $receita['anterior'] : null,
            ],
        ];
    }

    /** Percentual com uma casa decimal; null quando não há base para calcular. */
    private static function taxa(int $parte, int $base): ?float
    {
        return $base > 0 ? round($parte / $base * 100, 1) : null;
    }

    /** Horário de parede (fuso do estabelecimento) em que o atendimento começa. */
    private static function inicioLocal(string $alias): string
    {
        return "COALESCE({$alias}.data_hora, {$alias}.inicio::timestamp)";
    }

    private static function fimLocal(string $alias): string
    {
        return '('.self::inicioLocal($alias)." + ({$alias}.fim - {$alias}.inicio))";
    }

    /**
     * Agendamentos do tenant (e do profissional, se for o caso) que começam
     * no mês anterior ou no corrente, já com o horário local calculado e o
     * período ('atual' | 'anterior') a que pertencem.
     *
     * O filtro por `inicio` com um dia de folga só serve para usar o índice
     * (tenant_id, inicio); o corte exato é feito sobre o horário local.
     */
    private function agendamentosDoPeriodo(array $p, string $alias = 'a'): Builder
    {
        $inicioLocal = self::inicioLocal($alias);
        $formato = 'Y-m-d H:i:s';

        return DB::table("agendamentos as {$alias}")
            ->select("{$alias}.*")
            ->selectRaw("{$inicioLocal} AS inicio_local")
            ->selectRaw('CASE WHEN '.$inicioLocal." >= ?::timestamp THEN 'atual' ELSE 'anterior' END AS periodo", [$p['inicio_mes']->format($formato)])
            ->where("{$alias}.tenant_id", $p['tenant_id'])
            ->when($p['profissional_id'], fn (Builder $q, int $id) => $q->where("{$alias}.profissional_id", $id))
            ->where("{$alias}.inicio", '>=', $p['inicio_anterior']->copy()->subDay()->format('Y-m-d H:i:sP'))
            ->where("{$alias}.inicio", '<', $p['fim_mes']->copy()->addDay()->format('Y-m-d H:i:sP'))
            ->whereRaw("{$inicioLocal} >= ?::timestamp", [$p['inicio_anterior']->format($formato)])
            ->whereRaw("{$inicioLocal} < ?::timestamp", [$p['fim_mes']->format($formato)]);
    }

    /**
     * Faltas, confirmações e cancelamentos dos dois meses numa só consulta.
     *
     * @return array{atual: array<string, int>, anterior: array<string, int>}
     */
    private function resumoPorMes(array $p, Carbon $agora, int $horasRegra): array
    {
        $recebeuLembrete = '(x.lembrete_enviado OR x.confirmation_sent_at IS NOT NULL)';
        // Instante absoluto do início, para comparar com cancelado_em.
        $inicioAbsoluto = '(x.inicio_local AT TIME ZONE ?)';
        $limite = "({$inicioAbsoluto} - make_interval(hours => ?))";

        $linhas = DB::query()
            ->fromSub($this->agendamentosDoPeriodo($p), 'x')
            ->select('x.periodo')
            ->selectRaw("COUNT(*) FILTER (WHERE x.status <> 'cancelado' AND x.inicio_local <= ?::timestamp) AS atendimentos_passados", [$agora->format('Y-m-d H:i:s')])
            ->selectRaw("COUNT(*) FILTER (WHERE x.status <> 'cancelado' AND x.inicio_local <= ?::timestamp AND x.no_show) AS faltas", [$agora->format('Y-m-d H:i:s')])
            ->selectRaw("COUNT(*) FILTER (WHERE {$recebeuLembrete}) AS lembretes")
            ->selectRaw("COUNT(*) FILTER (WHERE {$recebeuLembrete} AND x.confirmed_by_client_at IS NOT NULL) AS confirmados")
            ->selectRaw("COUNT(*) FILTER (WHERE x.status = 'cancelado') AS cancelados")
            ->selectRaw("COUNT(*) FILTER (WHERE x.status = 'cancelado' AND x.cancelado_em <= {$limite}) AS cancelados_com_antecedencia", [$p['tz'], $horasRegra])
            ->selectRaw("COUNT(*) FILTER (WHERE x.status = 'cancelado' AND x.cancelado_em > {$limite}) AS cancelados_em_cima", [$p['tz'], $horasRegra])
            ->groupBy('x.periodo')
            ->get()
            ->keyBy('periodo');

        $vazio = [
            'atendimentos_passados' => 0, 'faltas' => 0, 'lembretes' => 0, 'confirmados' => 0,
            'cancelados' => 0, 'cancelados_com_antecedencia' => 0, 'cancelados_em_cima' => 0,
        ];

        return collect(['atual', 'anterior'])
            ->mapWithKeys(fn (string $periodo) => [$periodo => array_map(
                'intval',
                array_merge($vazio, array_intersect_key((array) ($linhas[$periodo] ?? []), $vazio)),
            )])
            ->all();
    }

    /**
     * Condição (SQL) de que o agendamento `$novo` ocupou o horário que o
     * cancelado `$cancelado` liberou: mesma agenda (profissional ou recurso),
     * horários que se sobrepõem e marcação feita depois do cancelamento.
     *
     * Cancelamentos antigos não têm `cancelado_em`; para eles vale "marcado
     * depois do agendamento cancelado", o que basta porque o painel e o bot
     * recusam dois agendamentos ativos no mesmo horário.
     */
    private static function ocupouHorarioLiberado(string $novo, string $cancelado): string
    {
        return "{$novo}.tenant_id = {$cancelado}.tenant_id"
            ." AND {$novo}.id <> {$cancelado}.id"
            ." AND {$novo}.status <> 'cancelado'"
            ." AND {$cancelado}.status = 'cancelado'"
            ." AND (({$cancelado}.profissional_id IS NOT NULL AND {$novo}.profissional_id = {$cancelado}.profissional_id)"
            ."   OR ({$cancelado}.recurso_id IS NOT NULL AND {$novo}.recurso_id = {$cancelado}.recurso_id))"
            .' AND '.self::inicioLocal($novo).' < '.self::fimLocal($cancelado)
            .' AND '.self::fimLocal($novo).' > '.self::inicioLocal($cancelado)
            ." AND {$novo}.created_at >= COALESCE({$cancelado}.cancelado_em, {$cancelado}.created_at + INTERVAL '1 second')";
    }

    /**
     * Horários cancelados (pelo início do atendimento) que foram ocupados de novo.
     *
     * @return array{atual: int, anterior: int}
     */
    private function horariosReaproveitados(array $p): array
    {
        $linhas = DB::query()
            ->fromSub($this->agendamentosDoPeriodo($p, 'c')->where('c.status', 'cancelado'), 'c')
            ->whereExists(fn (Builder $q) => $q->from('agendamentos as n')
                ->selectRaw('1')
                ->when($p['profissional_id'], fn (Builder $q, int $id) => $q->where('n.profissional_id', $id))
                ->whereRaw(self::ocupouHorarioLiberado('n', 'c')))
            ->select('c.periodo')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('c.periodo')
            ->pluck('total', 'periodo');

        return ['atual' => (int) ($linhas['atual'] ?? 0), 'anterior' => (int) ($linhas['anterior'] ?? 0)];
    }

    /**
     * Soma do valor dos agendamentos que ocuparam horários cancelados. Cada
     * agendamento conta uma vez, mesmo que cubra dois horários liberados;
     * faltas não entram, porque não geraram receita.
     *
     * @return array{atual: float, anterior: float}
     */
    private function receitaRecuperada(array $p): array
    {
        $linhas = DB::query()
            ->fromSub($this->agendamentosDoPeriodo($p, 'n')
                ->where('n.status', '<>', 'cancelado')
                ->where('n.no_show', false), 'n')
            ->whereExists(fn (Builder $q) => $q->from('agendamentos as c')
                ->selectRaw('1')
                ->whereRaw(self::ocupouHorarioLiberado('n', 'c')))
            ->select('n.periodo')
            ->selectRaw('COALESCE(SUM(n.valor_total), 0) AS total')
            ->groupBy('n.periodo')
            ->pluck('total', 'periodo');

        return ['atual' => (float) ($linhas['atual'] ?? 0), 'anterior' => (float) ($linhas['anterior'] ?? 0)];
    }
}
