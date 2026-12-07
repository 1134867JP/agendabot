<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Profissional;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MetricasRetornoTelasTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private Profissional $joao;

    private Profissional $pedro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));

        $this->admin = User::factory()->create();
        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Retorno',
            'slug' => 'barbearia-retorno',
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'plano' => 'pro',
            'subscription_status' => 'active',
        ]);
        $this->tenant->users()->attach($this->admin->id, ['papel' => 'admin', 'ativo' => true]);
        $this->joao = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'João', 'ativo' => true]);
        $this->pedro = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Pedro', 'ativo' => true]);

        $this->agendamento($this->joao, '2026-12-02 10:00', ['no_show' => true, 'status' => 'concluido']);
        $this->agendamento($this->pedro, '2026-12-03 10:00', ['status' => 'concluido']);
    }

    public function test_tela_hoje_mostra_o_resumo_do_mes_com_link_para_o_desempenho(): void
    {
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Dashboard')
                ->where('pode_ver_desempenho', true)
                ->where('metricas_retorno.mes.inicio', '2026-12-01')
                ->where('metricas_retorno.faltas.base', 2)
                ->where('metricas_retorno.faltas.taxa', 50)
                ->where('metricas_retorno.confirmacao.taxa', null));
    }

    public function test_profissional_ve_so_os_proprios_numeros_e_sem_link_para_o_desempenho(): void
    {
        $user = User::factory()->create();
        $this->tenant->users()->attach($user->id, ['papel' => 'profissional', 'ativo' => true]);
        $this->pedro->update(['user_id' => $user->id]);

        $this->actingAs($user)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pode_ver_desempenho', false)
                ->where('metricas_retorno.faltas.base', 1)
                ->where('metricas_retorno.faltas.taxa', 0));

        $this->actingAs($user)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.analytics'))
            ->assertForbidden();
    }

    public function test_desempenho_traz_a_secao_completa(): void
    {
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.analytics'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Analytics')
                ->where('retorno.faltas.taxa', 50)
                ->where('retorno.cancelamentos.horas_regra', 24)
                ->where('retorno.reaproveitados.quantidade', null)
                ->where('retorno.receita_recuperada.valor', null));
    }

    public function test_modo_triagem_nao_calcula_metricas_de_agenda(): void
    {
        $this->tenant->update(['modo_bot' => 'triagem']);

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('metricas_retorno', null));
    }

    private function agendamento(Profissional $profissional, string $inicioLocal, array $extra = []): Agendamento
    {
        $inicio = Carbon::parse($inicioLocal, 'America/Sao_Paulo');

        return Agendamento::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'profissional_id' => $profissional->id,
            'cliente_nome' => 'Cliente',
            'cliente_telefone' => '5554999990000',
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addMinutes(30),
            'data_hora' => $inicio,
            'duracao_minutos' => 30,
            'status' => 'confirmado',
            'origem' => 'bot',
        ], $extra));
    }
}
