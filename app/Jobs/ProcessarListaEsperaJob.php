<?php

namespace App\Jobs;

use App\Jobs\Concerns\RegistraFalha;
use App\Models\Agendamento;
use App\Services\ListaEsperaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Um horário foi cancelado: oferece a vaga ao primeiro da lista de espera que
 * serve. Pode rodar mais de uma vez para o mesmo cancelamento sem enviar duas
 * ofertas (só uma oferta pendente por vaga; ver ListaEsperaService).
 */
class ProcessarListaEsperaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RegistraFalha, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $agendamentoId) {}

    public function handle(ListaEsperaService $listaEspera): void
    {
        $agendamento = Agendamento::with(['tenant', 'profissional'])->find($this->agendamentoId);
        if ($agendamento) {
            $listaEspera->ofertarVaga($agendamento);
        }
    }

    public function failed(\Throwable $e): void
    {
        $this->registrarFalha($e, Agendamento::whereKey($this->agendamentoId)->value('tenant_id'), [
            'evento' => 'processar_lista_espera',
            'agendamento_id' => $this->agendamentoId,
        ]);
    }
}
