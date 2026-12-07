<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LimparProvidersAntigosDeIaMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_remove_provider_fallbacks_e_models_dos_provedores_removidos(): void
    {
        $antigo = $this->tenant('antigo', ['ai' => [
            'provider' => 'gemini',
            'fallback_providers' => ['groq', 'claude', 'openrouter'],
            'models' => ['gemini' => 'gemini-2.5-flash', 'groq' => 'x', 'claude' => 'claude-haiku-4-5'],
            'monthly_token_limit' => 500000,
        ], 'triagem' => ['ativa' => true]]);
        $soAntigo = $this->tenant('so-antigo', ['ai' => [
            'provider' => 'groq_qwen',
            'fallback_providers' => 'groq_gpt_oss,cloudflare',
            'models' => ['openrouter' => 'x'],
        ]]);
        $claude = $this->tenant('claude', ['ai' => ['provider' => 'claude', 'monthly_cost_limit_usd' => 5]]);
        $semAi = $this->tenant('sem-ai', ['triagem' => ['ativa' => true]]);
        $nulo = $this->tenant('nulo', null);

        $this->rodarMigration();

        $this->assertSame([
            'ai' => [
                'fallback_providers' => ['claude'],
                'models' => ['claude' => 'claude-haiku-4-5'],
                'monthly_token_limit' => 500000,
            ],
            'triagem' => ['ativa' => true],
        ], $antigo->fresh()->configuracoes);
        $this->assertSame([], $soAntigo->fresh()->configuracoes);
        $this->assertSame(['ai' => ['provider' => 'claude', 'monthly_cost_limit_usd' => 5]], $claude->fresh()->configuracoes);
        $this->assertSame(['triagem' => ['ativa' => true]], $semAi->fresh()->configuracoes);
        $this->assertNull($nulo->fresh()->configuracoes);
        // Depois da limpeza o tenant usa o Claude por padrão.
        $this->assertSame('claude', $antigo->fresh()->aiConfig()['provider']);
    }

    private function tenant(string $slug, ?array $configuracoes): Tenant
    {
        $tenant = Tenant::create(['nome' => $slug, 'slug' => $slug, 'tipo_servico' => 'barbeiro', 'ativo' => true]);
        DB::table('tenants')->where('id', $tenant->id)->update([
            'configuracoes' => $configuracoes === null ? null : json_encode($configuracoes),
        ]);

        return $tenant;
    }

    private function rodarMigration(): void
    {
        $migration = require database_path('migrations/2026_12_07_130000_limpar_providers_antigos_de_ia_dos_tenants.php');
        $migration->up();
        $migration->down();
    }
}
