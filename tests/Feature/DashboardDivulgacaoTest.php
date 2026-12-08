<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\OnboardingPresetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardDivulgacaoTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(): array
    {
        $user = User::factory()->create(['name' => 'Rafa']);
        $tenant = Tenant::create([
            'nome' => 'Barbearia Link',
            'slug' => 'barbearia-link',
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        $tenant->users()->attach($user->id, ['papel' => 'admin', 'ativo' => true]);

        return [$user, $tenant];
    }

    public function test_sem_servico_e_horario_o_link_nao_aparece(): void
    {
        [$user, $tenant] = $this->tenant();

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('divulgacao', null));
    }

    public function test_agenda_pronta_mostra_o_link_publico(): void
    {
        [$user, $tenant] = $this->tenant();
        $presets = app(OnboardingPresetService::class);
        $presets->aplicar($tenant, $presets->defaults($tenant, 'Rafa'));

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('divulgacao.url', route('publico.show', ['slug' => 'barbearia-link'])));
    }

    public function test_modo_triagem_nao_divulga_link(): void
    {
        [$user, $tenant] = $this->tenant();
        $presets = app(OnboardingPresetService::class);
        $presets->aplicar($tenant, $presets->defaults($tenant, 'Rafa'));
        $tenant->update(['modo_bot' => 'triagem']);

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('divulgacao', null));
    }
}
