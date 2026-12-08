<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ConfiguracoesAbasTest extends TestCase
{
    use RefreshDatabase;

    private function entrar(string $papel = 'admin'): array
    {
        $this->withoutVite();
        $tenant = Tenant::create([
            'nome' => 'Barbearia', 'slug' => 'barbearia-abas', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
        $user = User::factory()->create();
        $tenant->users()->attach($user->id, ['papel' => $papel]);

        return [$tenant, $user];
    }

    public function test_negocio_e_assistente_sao_abas_separadas(): void
    {
        [$tenant, $user] = $this->entrar();

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.configuracoes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Tenant/Configuracoes')->where('secao', 'negocio'));

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.configuracoes.assistente'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Tenant/Configuracoes')->where('secao', 'assistente'));
    }

    public function test_carteira_do_sinal_aparece_na_aba_pagamentos(): void
    {
        [$tenant, $user] = $this->entrar();
        $tenant->update(['configuracoes' => ['asaas_wallet_id' => '11111111-2222-3333-4444-555555555555']]);

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.opcoes-extras.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('asaasWalletId', '11111111-2222-3333-4444-555555555555'));
    }

    public function test_operador_nao_abre_o_assistente(): void
    {
        [$tenant, $user] = $this->entrar('operador');

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.configuracoes.assistente'))
            ->assertForbidden();
    }
}
