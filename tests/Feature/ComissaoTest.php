<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Profissional;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComissaoTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $dono;

    private Profissional $joao;

    private Profissional $pedro;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 18:00', 'America/Sao_Paulo'));

        $this->dono = User::factory()->create();
        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Comissão', 'slug' => 'barbearia-comissao', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'subscription_status' => 'active',
        ]);
        $this->tenant->users()->attach($this->dono->id, ['papel' => 'admin']);
        $this->joao = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'João', 'ativo' => true, 'comissao_percentual' => 40]);
        $this->pedro = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Pedro', 'ativo' => true]);

        $this->atendimento($this->joao, '2026-12-05 10:00', 50);
        $this->atendimento($this->joao, '2026-12-06 10:00', 70);
        $this->atendimento($this->joao, '2026-12-07 10:00', 50, ['no_show' => true, 'status' => 'concluido']);
        $this->atendimento($this->joao, '2026-12-08 10:00', 50, ['status' => 'cancelado']);
        $this->atendimento($this->joao, '2026-12-25 10:00', 50); // futuro: ainda não realizado
        $this->atendimento($this->joao, '2026-11-25 10:00', 999); // fora do período
        $this->atendimento($this->pedro, '2026-12-10 15:00', 45);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function atendimento(Profissional $profissional, string $quando, float $valor, array $extra = []): void
    {
        $inicio = Carbon::parse($quando, 'America/Sao_Paulo');
        Agendamento::create([
            'tenant_id' => $this->tenant->id, 'profissional_id' => $profissional->id,
            'cliente_nome' => 'Cliente', 'cliente_telefone' => '54999990000',
            'inicio' => $inicio, 'fim' => $inicio->copy()->addMinutes(30),
            'data_hora' => $inicio, 'duracao_minutos' => 30,
            'status' => 'confirmado', 'origem' => 'manual', 'valor_total' => $valor, ...$extra,
        ]);
    }

    public function test_fechamento_do_mes_por_profissional(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.comissoes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Tenant/Comissoes')
                ->where('filtros', ['de' => '2026-12-01', 'ate' => '2026-12-20'])
                ->where('relatorio.linhas.0.nome', 'João')
                ->where('relatorio.linhas.0.atendimentos', 2)
                ->where('relatorio.linhas.0.faturamento', 120)
                ->where('relatorio.linhas.0.comissao', 48)
                ->where('relatorio.linhas.0.ticket_medio', 60)
                ->where('relatorio.linhas.0.faltas', 1)
                ->where('relatorio.linhas.0.cancelados', 1)
                ->where('relatorio.linhas.1.nome', 'Pedro')
                ->where('relatorio.linhas.1.comissao', null)
                ->where('relatorio.totais.faturamento', 165)
                ->where('relatorio.totais.comissao', 48)
                ->where('podeEditar', true));
    }

    public function test_periodo_personalizado(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.comissoes.index', ['de' => '2026-11-01', 'ate' => '2026-11-30']))
            ->assertInertia(fn ($page) => $page
                ->where('relatorio.linhas.0.faturamento', 999)
                ->where('relatorio.totais.atendimentos', 1));
    }

    public function test_profissional_ve_so_a_propria_linha(): void
    {
        $usuario = User::factory()->create();
        $this->tenant->users()->attach($usuario->id, ['papel' => 'profissional']);
        $this->pedro->update(['user_id' => $usuario->id]);

        $this->actingAs($usuario)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.comissoes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('relatorio.linhas', 1)
                ->where('relatorio.linhas.0.nome', 'Pedro')
                ->where('podeEditar', false));
    }

    public function test_recepcao_nao_acessa(): void
    {
        $usuario = User::factory()->create();
        $this->tenant->users()->attach($usuario->id, ['papel' => 'operador']);

        $this->actingAs($usuario)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.comissoes.index'))
            ->assertForbidden();
    }

    public function test_exporta_planilha(): void
    {
        $csv = $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.comissoes.exportar'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('João;2;120,00;40,00;48,00;60,00;1;1', $csv);
        $this->assertStringContainsString('Total;3;165,00;;48,00;;1;1', $csv);
    }

    public function test_salva_percentual_no_profissional(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->put(route('tenant.profissionais.update', $this->pedro), ['nome' => 'Pedro', 'ativo' => true, 'comissao_percentual' => 35.5])
            ->assertSessionHasNoErrors();
        $this->assertSame(35.5, $this->pedro->fresh()->comissao_percentual);

        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->put(route('tenant.profissionais.update', $this->pedro), ['nome' => 'Pedro', 'ativo' => true, 'comissao_percentual' => 150])
            ->assertSessionHasErrors('comissao_percentual');
    }
}
