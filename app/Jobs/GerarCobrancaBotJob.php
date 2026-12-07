<?php

namespace App\Jobs;

use App\Jobs\Concerns\RegistraFalha;
use App\Models\CobrancaBot;
use App\Models\Tenant;
use App\Services\CobrancaBotService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Gera, no início de cada mês, a cobrança da taxa por agendamento feito pelo
 * bot no mês anterior (no fuso de cada estabelecimento). O valor da taxa é o
 * gravado no estabelecimento ao assinar/trocar de plano (config/plans.php).
 */
class GerarCobrancaBotJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RegistraFalha, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300, 600];

    public function handle(CobrancaBotService $cobrancas): void
    {
        $falhas = 0;

        Tenant::where('ativo', true)
            ->whereIn('subscription_status', ['active', 'past_due'])
            ->whereNotNull('asaas_customer_id')
            ->where('taxa_agendamento_bot', '>', 0)
            ->eachById(function (Tenant $tenant) use ($cobrancas, &$falhas): void {
                // Mês anterior + meses cuja cobrança falhou antes no Asaas.
                $periodos = CobrancaBot::where('tenant_id', $tenant->id)
                    ->where('status', 'falhou')
                    ->pluck('periodo')
                    ->push($cobrancas->periodoAnterior($tenant))
                    ->unique();

                foreach ($periodos as $periodo) {
                    $lock = Cache::lock("asaas:bot-charge:{$tenant->id}:{$periodo}", 120);
                    if (! $lock->get()) {
                        continue;
                    }

                    try {
                        $cobranca = $cobrancas->gerar($tenant, $periodo);
                        if ($cobranca instanceof CobrancaBot && $cobranca->status === 'falhou') {
                            $falhas++;
                        }
                    } finally {
                        $lock->release();
                    }
                }
            });

        // Lança para a fila tentar de novo (backoff): os períodos já cobrados
        // são ignorados e só as cobranças que falharam são refeitas.
        if ($falhas > 0) {
            throw new RuntimeException("GerarCobrancaBotJob: {$falhas} cobrança(s) da taxa do bot falharam no Asaas.");
        }
    }

    public function failed(\Throwable $e): void
    {
        $this->registrarFalha($e, null, ['evento' => 'gerar_cobranca_bot']);
    }
}
