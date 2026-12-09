<?php

namespace App\Jobs;

use App\Models\AgendamentoSerie;
use App\Services\SerieAgendamentoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mantém os horários fixos sem data de término sempre preenchidos até
 * SerieAgendamentoService::HORIZONTE_SEMANAS à frente.
 */
class GerarOcorrenciasSeriesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function handle(SerieAgendamentoService $series): void
    {
        AgendamentoSerie::query()
            ->where('ativa', true)
            ->whereNotNull('proxima_data')
            ->whereHas('tenant', fn ($q) => $q->where('ativo', true))
            ->with('tenant')
            ->eachById(function (AgendamentoSerie $serie) use ($series) {
                try {
                    $series->gerar($serie, now($serie->tenant->resolvedTimezone())->addWeeks(SerieAgendamentoService::HORIZONTE_SEMANAS));
                } catch (Throwable $e) {
                    Log::warning('Falha ao gerar ocorrências do horário fixo', ['serie_id' => $serie->id, 'erro' => $e->getMessage()]);
                }
            });
    }
}
