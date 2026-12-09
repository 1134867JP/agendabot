<?php

namespace App\Services;

use App\Exceptions\HorarioIndisponivelException;
use App\Models\Agendamento;
use App\Models\AgendamentoSerie;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Horário fixo (mensalista): cria e mantém as ocorrências de uma série.
 *
 * Cada ocorrência passa pelas mesmas regras do agendamento manual (expediente,
 * conflito, bloqueio, double-booking). Uma data que não cabe é pulada e
 * informada; as demais seguem. Séries sem fim são geradas aos poucos, até
 * HORIZONTE_SEMANAS à frente, pelo GerarOcorrenciasSeriesJob.
 */
class SerieAgendamentoService
{
    public const HORIZONTE_SEMANAS = 8;

    public const MAX_OCORRENCIAS = 52;

    /** Campos do agendamento que mudam a cada ocorrência e não vão para o modelo. */
    private const CAMPOS_DA_OCORRENCIA = ['inicio', 'fim', 'data_hora', 'tenant_id', 'serie_id'];

    public function __construct(private AgendamentoService $agendamentos) {}

    /**
     * Cria a primeira ocorrência (que precisa caber, senão nada é criado) e as
     * seguintes. $ocorrencias null = sem data para acabar.
     *
     * @return array{agendamento: Agendamento, serie: AgendamentoSerie, criados: int, pulados: list<string>}
     *
     * @throws HorarioIndisponivelException quando o primeiro horário não cabe
     */
    public function criar(Tenant $tenant, array $dados, int $intervaloSemanas, ?int $ocorrencias): array
    {
        $intervaloSemanas = max(1, min(4, $intervaloSemanas));
        $ocorrencias = $ocorrencias === null ? null : max(2, min(self::MAX_OCORRENCIAS, $ocorrencias));
        $tz = $tenant->resolvedTimezone();

        $inicio = Carbon::parse($dados['inicio'], $tz);
        $fim = Carbon::parse($dados['fim'], $tz);
        $duracao = (int) $inicio->diffInMinutes($fim);

        $primeiro = $this->agendamentos->criar($tenant, $dados);
        $local = $inicio->copy()->setTimezone($tz);

        $modelo = Arr::except($dados, self::CAMPOS_DA_OCORRENCIA);
        $modelo['duracao_total_minutos'] = $duracao;

        $serie = AgendamentoSerie::create([
            'tenant_id' => $tenant->id,
            'cliente_id' => $dados['cliente_id'] ?? null,
            'intervalo_semanas' => $intervaloSemanas,
            'ativa' => true,
            'hora' => $local->format('H:i'),
            'modelo' => $modelo,
            'proxima_data' => $local->copy()->addWeeks($intervaloSemanas)->toDateString(),
            'termina_em' => $ocorrencias
                ? $local->copy()->addWeeks($intervaloSemanas * ($ocorrencias - 1))->toDateString()
                : null,
        ]);
        $primeiro->update(['serie_id' => $serie->id]);

        $resultado = $this->gerar($serie, Carbon::now($tz)->addWeeks(self::HORIZONTE_SEMANAS));

        return [
            'agendamento' => $primeiro->fresh(),
            'serie' => $serie->fresh(),
            'criados' => $resultado['criados'] + 1,
            'pulados' => $resultado['pulados'],
        ];
    }

    /**
     * Gera as ocorrências pendentes até $ate (e até o fim da série, se houver).
     * Séries com fim são geradas inteiras de uma vez, independentemente de $ate.
     *
     * @return array{criados: int, pulados: list<string>}
     */
    public function gerar(AgendamentoSerie $serie, Carbon $ate): array
    {
        $criados = 0;
        $pulados = [];

        if (! $serie->ativa || ! $serie->proxima_data) {
            return compact('criados', 'pulados');
        }

        $tenant = $serie->tenant;
        $tz = $tenant->resolvedTimezone();
        $limite = $serie->termina_em ? $serie->termina_em->toDateString() : $ate->copy()->setTimezone($tz)->toDateString();
        $modelo = $serie->modelo;
        $duracao = (int) ($modelo['duracao_total_minutos'] ?? 30);
        unset($modelo['duracao_total_minutos']);

        $data = $serie->proxima_data->toDateString();
        while ($data <= $limite) {
            $inicio = Carbon::parse("{$data} {$serie->hora}", $tz);
            $fim = $inicio->copy()->addMinutes($duracao);

            $dados = [
                ...$modelo,
                'inicio' => $inicio,
                'fim' => $fim,
                'serie_id' => $serie->id,
                '_ignorar_antecedencia_maxima' => true,
            ];
            if (! empty($modelo['profissional_id'])) {
                $dados['data_hora'] = $inicio;
            }

            try {
                $this->agendamentos->criar($tenant, $dados);
                $criados++;
            } catch (HorarioIndisponivelException|QueryException) {
                $pulados[] = $data;
            } catch (ModelNotFoundException) {
                // Profissional ou espaço desativado/removido: a série não tem mais como seguir.
                $serie->update(['ativa' => false, 'proxima_data' => null, 'encerrada_em' => now()]);

                return compact('criados', 'pulados');
            }

            $data = Carbon::parse($data)->addWeeks($serie->intervalo_semanas)->toDateString();
        }

        $acabou = $serie->termina_em && $data > $serie->termina_em->toDateString();
        $serie->update(['proxima_data' => $acabou ? null : $data]);

        return compact('criados', 'pulados');
    }

    /**
     * Cancela esta ocorrência e todas as seguintes, e encerra a série.
     *
     * @return int quantos agendamentos foram cancelados
     */
    public function cancelarDaquiEmDiante(Agendamento $agendamento): int
    {
        $serie = $agendamento->serie;
        if (! $serie) {
            $this->agendamentos->cancelar($agendamento);

            return 1;
        }

        return DB::transaction(function () use ($serie, $agendamento) {
            $ocorrencias = Agendamento::where('serie_id', $serie->id)
                ->whereIn('status', ['agendado', 'confirmado'])
                ->where('inicio', '>=', $agendamento->inicio)
                ->get();

            // Um aviso só, do horário escolhido; as demais ocorrências caem em silêncio.
            foreach ($ocorrencias as $ocorrencia) {
                if ($ocorrencia->is($agendamento)) {
                    $this->agendamentos->cancelar($ocorrencia);
                } else {
                    Agendamento::semAvisoNoCelular(fn () => $this->agendamentos->cancelar($ocorrencia));
                }
            }

            $serie->update(['ativa' => false, 'proxima_data' => null, 'encerrada_em' => now()]);

            return $ocorrencias->count();
        });
    }

    /** Datas puladas no formato curto usado nas mensagens do painel ("12/01, 19/01"). */
    public static function formatarDatas(array $datas): string
    {
        return collect($datas)->map(fn (string $d) => Carbon::parse($d)->format('d/m'))->join(', ', ' e ');
    }
}
