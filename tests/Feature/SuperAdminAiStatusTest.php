<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SuperAdminAiStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.default_provider' => 'claude',
            'ai.fallback_providers' => ['gemini'],
            'ai.providers.claude.key' => 'test-key',
            'ai.providers.claude.model' => 'claude-haiku-test',
            'ai.providers.gemini.key' => null,
            'ai.providers.gemini.model' => 'gemini-test',
        ]);
    }

    public function test_superadmin_visualiza_ia_configurada_e_ultima_ia_usada(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $tenant = Tenant::create([
            'nome' => 'Tenant IA',
            'slug' => 'tenant-ia',
            'tipo_servico' => 'personalizado',
            'ativo' => true,
        ]);

        TokenUsage::create([
            'tenant_id' => $tenant->id,
            'provider' => 'claude',
            'model' => 'claude-haiku-real',
            'input_tokens' => 10,
            'output_tokens' => 5,
            'created_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->get(route('superadmin.tokens'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/TokenUsage')
                ->where('ia.padrao.label', 'Claude')
                ->where('ia.padrao.model', 'claude-haiku-test')
                ->where('ia.padrao.configurado', true)
                ->where('ia.fallbacks.0.label', 'Gemini')
                ->where('ia.fallbacks.0.configurado', false)
                ->where('ia.ultima_chamada.label', 'Claude')
                ->where('ia.ultima_chamada.model', 'claude-haiku-real')
            );
    }

    public function test_superadmin_ve_preco_dos_modelos_claude_e_projecao_do_mes(): void
    {
        config(['ai.providers.claude.model' => 'claude-haiku-4-5-20251001']);
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $tenant = Tenant::create(['nome' => 'Tenant IA', 'slug' => 'tenant-ia', 'tipo_servico' => 'barbeiro', 'ativo' => true]);
        TokenUsage::create([
            'tenant_id' => $tenant->id,
            'provider' => 'claude',
            'model' => 'claude-haiku-4-5-20251001',
            'input_tokens' => 1_000_000,
            'output_tokens' => 100_000,
            'cost_usd' => 1.5,
            'created_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->get(route('superadmin.tokens'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modelosClaude.0.model', 'claude-haiku-4-5-20251001')
                ->where('modelosClaude.0.em_uso', true)
                ->where('modelosClaude.0.projecao_mes_usd', 1.5)
                ->where('modelosClaude.2.model', 'claude-haiku-5-5')
                ->where('modelosClaude.2.em_uso', false)
                ->where('modelosClaude.2.input', 0.1)
                ->where('modelosClaude.2.prompt_longo.acima_de_tokens', 100_000)
                // (1M x 0,10 + 100 mil x 0,50) / 1M x 1,3 (tokenizer novo conta ~30% a mais)
                ->where('modelosClaude.2.projecao_mes_usd', 0.195)
            );
    }

    public function test_usuario_comum_nao_acessa_status_de_ia_do_superadmin(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('superadmin.tokens'))
            ->assertForbidden();
    }
}
