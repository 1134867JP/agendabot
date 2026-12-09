<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Services\ReengajamentoService;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Uma vez por dia, de manhã: convida para voltar quem sumiu, nos
 * estabelecimentos que ligaram a opção. No WhatsApp oficial (Meta) a
 * mensagem livre fora da janela de 24h não é aceita, então fica de fora.
 */
class ReengajarClientesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function handle(ReengajamentoService $reengajamento): void
    {
        Tenant::query()
            ->where('ativo', true)
            ->where('whatsapp_conectado', true)
            ->whereIn('subscription_status', ['trial', 'active'])
            ->where(fn ($q) => $q->whereNull('whatsapp_provider')->orWhere('whatsapp_provider', '!=', WhatsAppManager::META_CLOUD))
            ->eachById(function (Tenant $tenant) use ($reengajamento) {
                if (! $tenant->reengajamentoConfig()['ativo']) {
                    return;
                }

                try {
                    $total = $reengajamento->convidarDoDia($tenant);
                    if ($total > 0) {
                        Log::info('REENGAJAMENTO_ENVIADO', ['tenant_id' => $tenant->id, 'total' => $total]);
                    }
                } catch (Throwable $e) {
                    Log::warning('Falha no reengajamento', ['tenant_id' => $tenant->id, 'erro' => $e->getMessage()]);
                }
            });
    }
}
