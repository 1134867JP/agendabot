<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Services\WhatsApp\EvolutionProvider;
use App\Services\WhatsApp\ProvedorWhatsAppIndisponivelException;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppManagerTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $slug, array $attrs = []): Tenant
    {
        return Tenant::create(array_merge(['nome' => $slug, 'tipo_servico' => 'barbearia', 'slug' => $slug, 'ativo' => true], $attrs))->refresh();
    }

    public function test_padrao_e_evolution(): void
    {
        $tenant = $this->tenant('a');

        $this->assertSame('evolution', $tenant->whatsapp_provider);
        $this->assertInstanceOf(EvolutionProvider::class, app(WhatsAppManager::class)->paraTenant($tenant));
    }

    public function test_meta_cloud_sem_credenciais_falha_com_mensagem_clara(): void
    {
        $tenant = $this->tenant('b', ['whatsapp_provider' => 'meta_cloud']);

        $this->expectException(ProvedorWhatsAppIndisponivelException::class);
        $this->expectExceptionMessage('conexão não foi concluída');
        app(WhatsAppManager::class)->paraTenant($tenant);
    }

    public function test_escolha_de_um_tenant_nao_afeta_o_outro(): void
    {
        $a = $this->tenant('a');
        $b = $this->tenant('b', ['whatsapp_provider' => 'meta_cloud']);
        $manager = app(WhatsAppManager::class);

        $this->assertSame('evolution', $manager->paraTenant($a)->nome());
        try {
            $manager->paraTenant($b);
            $this->fail('Esperava indisponível.');
        } catch (ProvedorWhatsAppIndisponivelException) {
        }
        $this->assertSame('evolution', $manager->paraTenant($a->fresh())->nome());
    }

    public function test_provedor_desconhecido_gera_erro(): void
    {
        $this->expectException(ProvedorWhatsAppIndisponivelException::class);
        app(WhatsAppManager::class)->resolver('xyz');
    }
}
