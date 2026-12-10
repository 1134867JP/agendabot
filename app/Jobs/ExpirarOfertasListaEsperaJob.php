<?php

namespace App\Jobs;

use App\Jobs\Concerns\RegistraFalha;
use App\Models\ListaEsperaOferta;
use App\Services\ListaEsperaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Roda a cada minuto: ofertas da lista de espera cujo prazo acabou passam a
 * vaga para o próximo da fila, e quem esperava um período que já passou sai
 * da fila (status "expirado").
 */
class ExpirarOfertasListaEsperaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RegistraFalha, SerializesModels;

    /**
     * Varredura agendada: o scheduler a redispara no próximo ciclo, então não há
     * reexecução automática, e o timeout fica abaixo do retry_after da fila (90s) para o
     * job não ser reentregue enquanto ainda roda.
     */
    public int $tries = 1;

    public int $timeout = 80;

    public function handle(ListaEsperaService $listaEspera): void
    {
        ListaEsperaOferta::query()
            ->where('status', ListaEsperaOferta::PENDENTE)
            ->where('expira_em', '<=', now())
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use ($listaEspera) {
                try {
                    $listaEspera->expirar($id);
                } catch (\Throwable $e) {
                    // Uma oferta com problema não pode travar as outras; a próxima rodada tenta de novo.
                    Log::error('LISTA_ESPERA_EXPIRAR_FALHOU', ['oferta_id' => $id, 'erro' => $e->getMessage()]);
                }
            });

        $listaEspera->expirarPeriodosVencidos();
    }

    public function failed(\Throwable $e): void
    {
        $this->registrarFalha($e, null, ['evento' => 'expirar_ofertas_lista_espera']);
    }
}
