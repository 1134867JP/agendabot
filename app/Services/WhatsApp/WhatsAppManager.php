<?php

namespace App\Services\WhatsApp;

use App\Models\Tenant;
use Illuminate\Contracts\Container\Container;

/** Resolve o provedor de WhatsApp de cada tenant (tenants.whatsapp_provider). */
class WhatsAppManager
{
    public const EVOLUTION = 'evolution';

    public const META_CLOUD = 'meta_cloud';

    public function __construct(private readonly Container $container) {}

    public function paraTenant(Tenant $tenant): WhatsAppProvider
    {
        $nome = $tenant->whatsapp_provider ?: self::EVOLUTION;

        if ($nome === self::META_CLOUD && ! $tenant->temCredenciaisMeta()) {
            throw new ProvedorWhatsAppIndisponivelException(
                'O WhatsApp oficial da Meta está selecionado, mas a conexão não foi concluída. Reconecte em Configurações > WhatsApp.'
            );
        }

        return $this->resolver($nome);
    }

    public function resolver(string $nome): WhatsAppProvider
    {
        return match ($nome) {
            self::EVOLUTION => $this->container->make(EvolutionProvider::class),
            self::META_CLOUD => $this->container->make(MetaCloudProvider::class),
            default => throw new ProvedorWhatsAppIndisponivelException("Provedor de WhatsApp desconhecido: {$nome}."),
        };
    }
}
