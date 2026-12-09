<?php

namespace App\Services;

use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fechamento por profissional num período: atendimentos realizados,
 * faturamento, comissão, ticket médio, faltas e cancelamentos.
 *
 * "Realizado" segue a mesma regra da ficha do cliente: horário que já passou,
 * não foi cancelado e não virou falta (muita equipe não marca "concluído").
 */
class ComissaoService
{
    private const HORARIO = 'COALESCE(a.data_hora, a.inicio)';

    /**
     * @return array{
     *     linhas: list<array{profissional_id: int, nome: string, comissao_percentual: ?float, atendimentos: int, faturamento: float, comissao: ?float, ticket_medio: ?float, faltas: int, cancelados: int}>,
     *     totais: array{atendimentos: int, faturamento: float, comissao: float, faltas: int, cancelados: int}
     * }
     */
    public function relatorio(Tenant $tenant, Carbon $de, Carbon $ate, ?int $profissionalId = null): array
    {
        $tz = $tenant->resolvedTimezone();
        $inicio = $de->copy()->setTimezone($tz)->startOfDay();
        $fim = $ate->copy()->setTimezone($tz)->endOfDay();
        $agora = now();
        $horario = self::HORARIO;

        $linhas = DB::table('profissionais as p')
            ->leftJoin('agendamentos as a', function ($join) use ($inicio, $fim, $horario) {
                $join->on('a.profissional_id', '=', 'p.id')
                    ->whereRaw("{$horario} BETWEEN ? AND ?", [$inicio, $fim]);
            })
            ->where('p.tenant_id', $tenant->id)
            ->when($profissionalId, fn ($q) => $q->where('p.id', $profissionalId))
            ->groupBy('p.id', 'p.nome', 'p.comissao_percentual', 'p.ativo')
            // Inativo só aparece se atendeu no período.
            ->havingRaw('p.ativo OR COUNT(a.id) > 0')
            ->orderBy('p.nome')
            ->selectRaw("
                p.id AS profissional_id,
                p.nome,
                p.comissao_percentual,
                COUNT(a.id) FILTER (WHERE a.status <> 'cancelado' AND COALESCE(a.no_show, false) = false AND {$horario} < ?) AS atendimentos,
                COALESCE(SUM(a.valor_total) FILTER (WHERE a.status <> 'cancelado' AND COALESCE(a.no_show, false) = false AND {$horario} < ?), 0) AS faturamento,
                COUNT(a.id) FILTER (WHERE a.no_show = true) AS faltas,
                COUNT(a.id) FILTER (WHERE a.status = 'cancelado') AS cancelados
            ", [$agora, $agora])
            ->get()
            ->map(function ($linha) {
                $faturamento = round((float) $linha->faturamento, 2);
                $percentual = $linha->comissao_percentual !== null ? (float) $linha->comissao_percentual : null;
                $atendimentos = (int) $linha->atendimentos;

                return [
                    'profissional_id' => (int) $linha->profissional_id,
                    'nome' => $linha->nome,
                    'comissao_percentual' => $percentual,
                    'atendimentos' => $atendimentos,
                    'faturamento' => $faturamento,
                    'comissao' => $percentual !== null ? round($faturamento * $percentual / 100, 2) : null,
                    'ticket_medio' => $atendimentos > 0 ? round($faturamento / $atendimentos, 2) : null,
                    'faltas' => (int) $linha->faltas,
                    'cancelados' => (int) $linha->cancelados,
                ];
            })
            ->values()
            ->all();

        $soma = fn (string $campo) => array_sum(array_map(fn ($l) => $l[$campo] ?? 0, $linhas));

        return [
            'linhas' => $linhas,
            'totais' => [
                'atendimentos' => (int) $soma('atendimentos'),
                'faturamento' => round((float) $soma('faturamento'), 2),
                'comissao' => round((float) $soma('comissao'), 2),
                'faltas' => (int) $soma('faltas'),
                'cancelados' => (int) $soma('cancelados'),
            ],
        ];
    }
}
