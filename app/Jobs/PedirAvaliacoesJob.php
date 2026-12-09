<?php

namespace App\Jobs;

use App\Models\Agendamento;
use App\Services\AvaliacaoService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pede a nota pelo WhatsApp ~1h depois do fim do atendimento concluído, só em
 * horário comercial (9h às 21h no fuso do estabelecimento) e no máximo até
 * 20h depois do atendimento.
 */
class PedirAvaliacoesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const HORA_INICIO = 9;

    public const HORA_FIM = 21;

    public int $tries = 1;

    public int $timeout = 300;

    public function handle(AvaliacaoService $avaliacoes): void
    {
        $fim = 'COALESCE(agendamentos.fim, agendamentos.data_hora + (COALESCE(agendamentos.duracao_minutos, 30) * INTERVAL \'1 minute\'))';

        Agendamento::query()
            ->with(['tenant', 'profissional', 'cliente'])
            ->where('status', 'concluido')
            ->where(fn ($q) => $q->where('no_show', false)->orWhereNull('no_show'))
            ->whereRaw("{$fim} BETWEEN ? AND ?", [now()->subHours(20), now()->subHour()])
            ->whereDoesntHave('avaliacao')
            ->whereHas('tenant', fn ($q) => $q->where('ativo', true)
                ->where('whatsapp_conectado', true)
                ->whereIn('subscription_status', ['trial', 'active']))
            ->eachById(function (Agendamento $agendamento) use ($avaliacoes) {
                $tenant = $agendamento->tenant;
                if (! $tenant->avaliacaoConfig()['ativo']) {
                    return;
                }
                $hora = Carbon::now($tenant->resolvedTimezone())->hour;
                if ($hora < self::HORA_INICIO || $hora >= self::HORA_FIM) {
                    return;
                }

                try {
                    $avaliacoes->pedir($agendamento);
                } catch (Throwable $e) {
                    Log::warning('Falha ao pedir avaliação', ['agendamento_id' => $agendamento->id, 'erro' => $e->getMessage()]);
                }
            });
    }
}
