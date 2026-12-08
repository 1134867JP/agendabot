<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\WhatsApp\MetaCloudProvider;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Console\Command;

/** Cria (ou confere) o modelo do lembrete na conta de cada estabelecimento ligado à Meta. */
class CriarTemplateLembreteMeta extends Command
{
    protected $signature = 'meta:template-lembrete {slug? : só este estabelecimento}';

    protected $description = 'Cria o modelo do lembrete de confirmação na conta do WhatsApp Business dos estabelecimentos conectados pela Meta';

    public function handle(MetaCloudProvider $provider): int
    {
        $tenants = Tenant::query()
            ->where('ativo', true)
            ->where('whatsapp_provider', WhatsAppManager::META_CLOUD)
            ->when($this->argument('slug'), fn ($q, $slug) => $q->where('slug', $slug))
            ->get();

        if ($tenants->isEmpty()) {
            $this->warn('Nenhum estabelecimento conectado pela Meta.');

            return self::SUCCESS;
        }

        $falhas = 0;
        foreach ($tenants as $tenant) {
            $resultado = $provider->garantirTemplateLembrete($tenant);
            if ($resultado->sucesso) {
                $this->line("  {$tenant->slug}: <info>OK</info>");
            } else {
                $falhas++;
                $this->line("  {$tenant->slug}: <error>FALHOU</error> {$resultado->erro}");
            }
        }

        if ($falhas > 0) {
            $this->error("Concluído com {$falhas} falha(s).");

            return self::FAILURE;
        }

        $this->info('Concluído. A aprovação do modelo pela Meta pode levar alguns minutos.');

        return self::SUCCESS;
    }
}
