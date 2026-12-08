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
        return $this->resolver($tenant->whatsapp_provider ?: self::EVOLUTION);
    }

    public function resolver(string $nome): WhatsAppProvider
    {
        return match ($nome) {
            self::EVOLUTION => $this->container->make(EvolutionProvider::class),
            self::META_CLOUD => throw new ProvedorWhatsAppIndisponivelException(
                'O provedor WhatsApp Cloud API (Meta) ainda não está disponível.'
            ),
            default => throw new ProvedorWhatsAppIndisponivelException("Provedor de WhatsApp desconhecido: {$nome}."),
        };
    }
}
