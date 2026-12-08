<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\OnboardingPresetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OnboardingServicosSugeridosTest extends TestCase
{
    use RefreshDatabase;

    private function tenantComDono(string $tipo): array
    {
        $user = User::factory()->create(['name' => 'Ana']);
        $tenant = Tenant::create([
            'nome' => 'Negócio '.$tipo,
            'slug' => 'negocio-'.$tipo.'-'.uniqid(),
            'tipo_servico' => $tipo,
            'ativo' => true,
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        $tenant->users()->attach($user->id, ['papel' => 'admin']);

        return [$user, $tenant];
    }

    private function dados(array $overrides = []): array
    {
        return array_merge([
            'nome_item' => 'Ana',
            'nome_servico' => 'Consulta',
            'duracao_minutos' => 50,
            'valor' => 120,
            'dias_atendimento' => 'segunda_sexta',
            'hora_abertura' => '08:00',
            'hora_fechamento' => '18:00',
            'perfil_regras' => 'equilibrado',
        ], $overrides);
    }

    public function test_step3_sugere_servicos_do_ramo(): void
    {
        [$user, $tenant] = $this->tenantComDono('clinica');

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenant->id])
            ->get(route('onboarding.step3'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Step3')
                ->where('defaults.servicos_extras.1.nome', 'Avaliação fisioterapêutica')
                ->where('defaults.servicos_extras.1.marcado', false));
    }

    public function test_cria_servicos_marcados_ligados_ao_primeiro_profissional(): void
    {
        [$user, $tenant] = $this->tenantComDono('clinica');

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenant->id])
            ->post(route('onboarding.step3.store'), $this->dados([
                'servicos_extras' => [
                    ['nome' => 'Sessão de fisioterapia', 'duracao_minutos' => 50, 'valor' => 100],
                    ['nome' => 'Pilates', 'duracao_minutos' => 50, 'valor' => 80],
                    // Repetido e igual ao principal: ignorados.
                    ['nome' => 'pilates', 'duracao_minutos' => 60, 'valor' => 90],
                    ['nome' => 'Consulta', 'duracao_minutos' => 30, 'valor' => 10],
                ],
            ]))
            ->assertRedirect(route('onboarding.sucesso'));

        $servicos = $tenant->servicos()->orderBy('nome')->get();
        $this->assertSame(['Consulta', 'Pilates', 'Sessão de fisioterapia'], $servicos->pluck('nome')->all());
        $this->assertSame(120.0, (float) $servicos->firstWhere('nome', 'Consulta')->valor_min);
        $this->assertSame(80.0, (float) $servicos->firstWhere('nome', 'Pilates')->valor_min);

        $profissional = $tenant->profissionais()->firstOrFail();
        $this->assertSame(3, $profissional->servicos()->count());
    }

    public function test_sem_extras_mantem_comportamento_antigo(): void
    {
        [$user, $tenant] = $this->tenantComDono('barbeiro');

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenant->id])
            ->post(route('onboarding.step3.store'), $this->dados(['nome_servico' => 'Corte', 'duracao_minutos' => 30]))
            ->assertRedirect(route('onboarding.sucesso'));

        $this->assertSame(1, $tenant->servicos()->count());
    }

    public function test_quadra_ignora_servicos_extras(): void
    {
        [$user, $tenant] = $this->tenantComDono('quadra');

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenant->id])
            ->post(route('onboarding.step3.store'), $this->dados([
                'nome_item' => 'Quadra 1',
                'nome_servico' => 'Reserva',
                'duracao_minutos' => 60,
                'servicos_extras' => [['nome' => 'Aula', 'duracao_minutos' => 60, 'valor' => 50]],
            ]))
            ->assertRedirect(route('onboarding.sucesso'));

        $this->assertSame(0, $tenant->servicos()->count());
        $this->assertSame(1, $tenant->recursos()->count());
    }

    public function test_valida_duracao_dos_extras(): void
    {
        [$user, $tenant] = $this->tenantComDono('estetica');

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenant->id])
            ->post(route('onboarding.step3.store'), $this->dados([
                'servicos_extras' => [['nome' => 'Manicure', 'duracao_minutos' => 7, 'valor' => 35]],
            ]))
            ->assertSessionHasErrors('servicos_extras.0.duracao_minutos');

        $this->assertSame(0, $tenant->servicos()->count());
    }

    public function test_todo_ramo_com_sugestoes_usa_duracoes_aceitas(): void
    {
        $service = app(OnboardingPresetService::class);

        foreach (['barbeiro', 'estetica', 'clinica', 'studio', 'quadra', 'personalizado'] as $tipo) {
            foreach ($service->servicosSugeridos($tipo) as $sugestao) {
                $this->assertContains($sugestao['duracao_minutos'], [15, 30, 45, 50, 60, 90, 120], $tipo);
            }
        }
    }
}
