<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\ClientePacote;
use App\Models\Pacote;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AgendamentoService;
use App\Services\PacoteService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PacoteTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $dono;

    private Profissional $joao;

    private Servico $corte;

    private Servico $barba;

    private Cliente $cliente;

    private Pacote $pacote;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00', 'America/Sao_Paulo')); // segunda

        $this->dono = User::factory()->create();
        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Pacote', 'slug' => 'barbearia-pacote', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'subscription_status' => 'active',
        ]);
        $this->tenant->users()->attach($this->dono->id, ['papel' => 'admin']);

        $this->joao = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'João', 'ativo' => true]);
        foreach ([1, 2, 3, 4, 5, 6] as $dia) {
            $this->joao->horarios()->create(['dia_semana' => $dia, 'hora_inicio' => '08:00', 'hora_fim' => '19:00', 'duracao_slot' => 30]);
        }
        $this->corte = Servico::create(['tenant_id' => $this->tenant->id, 'nome' => 'Corte', 'valor_min' => 50, 'duracao_minutos' => 30, 'ativo' => true]);
        $this->barba = Servico::create(['tenant_id' => $this->tenant->id, 'nome' => 'Barba', 'valor_min' => 30, 'duracao_minutos' => 30, 'ativo' => true]);
        $this->cliente = Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => 'Carlos', 'telefone' => '54999990000']);
        $this->pacote = Pacote::create([
            'tenant_id' => $this->tenant->id, 'servico_id' => $this->corte->id, 'nome' => '4 cortes',
            'sessoes' => 4, 'valor' => 160, 'validade_dias' => 60, 'ativo' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function painel()
    {
        return $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id]);
    }

    private function vender(): ClientePacote
    {
        return app(PacoteService::class)->vender($this->tenant, $this->cliente, $this->pacote);
    }

    private function agendarPeloPainel(string $inicio, array $servicoIds): Agendamento
    {
        $this->painel()->post(route('tenant.agendamentos.store'), [
            'profissional_id' => $this->joao->id,
            'cliente_nome' => 'Carlos',
            'cliente_telefone' => '54999990000',
            'inicio' => $inicio,
            'fim' => Carbon::parse($inicio)->addMinutes(30)->format('Y-m-d H:i:s'),
            'servico_ids' => $servicoIds,
        ])->assertSessionHasNoErrors();

        return Agendamento::latest('id')->firstOrFail();
    }

    public function test_cadastra_pacote_pelo_painel(): void
    {
        $this->painel()->post(route('tenant.pacotes.store'), [
            'nome' => '10 barbas', 'servico_id' => $this->barba->id, 'sessoes' => 10, 'valor' => 250, 'validade_dias' => null,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pacotes', ['tenant_id' => $this->tenant->id, 'nome' => '10 barbas', 'sessoes' => 10, 'validade_dias' => null]);

        $this->painel()->get(route('tenant.pacotes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Tenant/Pacotes/Index')->has('pacotes', 2)->has('servicos', 2));
    }

    public function test_vende_pacote_na_ficha_do_cliente(): void
    {
        $this->painel()->post(route('tenant.clientes.pacotes.store', $this->cliente), [
            'pacote_id' => $this->pacote->id, 'valor_pago' => 150,
        ])->assertSessionHasNoErrors();

        $vendido = ClientePacote::sole();
        $this->assertSame(4, $vendido->sessoes_total);
        $this->assertSame(150.0, (float) $vendido->valor_pago);
        $this->assertSame('2027-02-05', $vendido->expira_em->toDateString());

        $this->painel()->get(route('tenant.clientes.show', $this->cliente))
            ->assertInertia(fn ($page) => $page
                ->where('pacotes.0.saldo', 4)
                ->where('pacotes.0.vencido', false)
                ->has('pacotesDisponiveis', 1));
    }

    public function test_agendamento_do_servico_usa_sessao_e_valor_proporcional(): void
    {
        $vendido = $this->vender();

        $agendamento = $this->agendarPeloPainel('2026-12-08 10:00:00', [$this->corte->id]);

        $this->assertSame($vendido->id, $agendamento->cliente_pacote_id);
        $this->assertSame(40.0, (float) $agendamento->valor_total);
        $this->assertSame(3, $vendido->fresh()->saldo());
    }

    public function test_combo_so_desconta_o_servico_do_pacote(): void
    {
        $this->vender();

        $agendamento = $this->agendarPeloPainel('2026-12-08 10:00:00', [$this->corte->id, $this->barba->id]);

        $this->assertNotNull($agendamento->cliente_pacote_id);
        $this->assertSame(70.0, (float) $agendamento->valor_total); // 40 (sessão) + 30 (barba)
    }

    public function test_outro_servico_nao_usa_o_pacote(): void
    {
        $vendido = $this->vender();

        $agendamento = $this->agendarPeloPainel('2026-12-08 10:00:00', [$this->barba->id]);

        $this->assertNull($agendamento->cliente_pacote_id);
        $this->assertSame(4, $vendido->fresh()->saldo());
    }

    public function test_cancelar_devolve_a_sessao(): void
    {
        $vendido = $this->vender();
        $agendamento = $this->agendarPeloPainel('2026-12-08 10:00:00', [$this->corte->id]);
        $this->assertSame(3, $vendido->fresh()->saldo());

        $agendamento->update(['status' => 'cancelado']);

        $this->assertSame(4, $vendido->fresh()->saldo());
    }

    public function test_sem_saldo_ou_vencido_cobra_normal(): void
    {
        $vendido = $this->vender();
        $vendido->update(['sessoes_total' => 2]);
        $this->agendarPeloPainel('2026-12-08 10:00:00', [$this->corte->id]);
        $this->agendarPeloPainel('2026-12-08 11:00:00', [$this->corte->id]);

        $terceiro = $this->agendarPeloPainel('2026-12-08 12:00:00', [$this->corte->id]);
        $this->assertNull($terceiro->cliente_pacote_id);
        $this->assertSame(50.0, (float) $terceiro->valor_total);

        $vendido->update(['sessoes_total' => 10, 'expira_em' => '2026-12-09']);
        $depoisDoVencimento = $this->agendarPeloPainel('2026-12-10 10:00:00', [$this->corte->id]);
        $this->assertNull($depoisDoVencimento->cliente_pacote_id);
    }

    public function test_agendamento_pelo_bot_usa_sessao_e_avisa(): void
    {
        $vendido = $this->vender();

        $agendamento = app(AgendamentoService::class)->criarAgendamentoV2($this->tenant, [
            'cliente_id' => $this->cliente->id,
            'data' => '2026-12-09',
            'horario' => '15:00',
            'profissional_id' => $this->joao->id,
            'servico_ids' => [$this->corte->id],
            'cliente_nome' => 'Carlos',
            'cliente_telefone' => '54999990000',
        ])->fresh();

        $this->assertSame($vendido->id, $agendamento->cliente_pacote_id);
        $this->assertSame('Usou 1 sessão do pacote 4 cortes (restam 3).', $agendamento->resumoPacote());
    }

    public function test_nao_gera_cobranca_de_sinal_para_atendimento_do_pacote(): void
    {
        $this->vender();
        $agendamento = $this->agendarPeloPainel('2026-12-08 10:00:00', [$this->corte->id]);

        $this->painel()->post(route('tenant.agendamentos.sinal', $agendamento))
            ->assertSessionHas('erro', 'Este atendimento já está pago pelo pacote do cliente.');
    }

    public function test_venda_so_pode_ser_removida_sem_sessoes_usadas(): void
    {
        $vendido = $this->vender();
        $this->agendarPeloPainel('2026-12-08 10:00:00', [$this->corte->id]);

        $this->painel()->delete(route('tenant.clientes.pacotes.destroy', [$this->cliente, $vendido]))
            ->assertSessionHas('erro');
        $this->assertModelExists($vendido);

        Agendamento::query()->update(['status' => 'cancelado']);
        $this->painel()->delete(route('tenant.clientes.pacotes.destroy', [$this->cliente, $vendido]))
            ->assertSessionHas('success');
        $this->assertModelMissing($vendido);
    }

    public function test_excluir_pacote_vendido_so_desativa(): void
    {
        $this->vender();

        $this->painel()->delete(route('tenant.pacotes.destroy', $this->pacote))->assertSessionHas('success');

        $this->assertFalse($this->pacote->fresh()->ativo);
        $this->assertSame(1, ClientePacote::count());
    }

    public function test_isolamento_entre_estabelecimentos(): void
    {
        $outro = Tenant::create(['nome' => 'Outro', 'slug' => 'outro', 'tipo_servico' => 'barbeiro', 'ativo' => true, 'subscription_status' => 'active']);
        $intruso = User::factory()->create();
        $outro->users()->attach($intruso->id, ['papel' => 'admin']);
        $vendido = $this->vender();

        $comoIntruso = fn () => $this->actingAs($intruso)->withSession(['tenant_id' => $outro->id]);
        $comoIntruso()->patch(route('tenant.pacotes.update', $this->pacote), ['nome' => 'x', 'servico_id' => $this->corte->id, 'sessoes' => 2, 'valor' => 1])
            ->assertNotFound();
        $comoIntruso()->delete(route('tenant.pacotes.destroy', $this->pacote))->assertNotFound();
        $comoIntruso()->delete(route('tenant.clientes.pacotes.destroy', [$this->cliente, $vendido]))->assertNotFound();
        $comoIntruso()->post(route('tenant.clientes.pacotes.store', $this->cliente), ['pacote_id' => $this->pacote->id])->assertNotFound();

        $this->assertSame('4 cortes', $this->pacote->fresh()->nome);
        $this->assertModelExists($vendido);
    }

    public function test_profissional_nao_vende_pacote(): void
    {
        $user = User::factory()->create();
        $this->tenant->users()->attach($user->id, ['papel' => 'profissional']);
        $this->joao->update(['user_id' => $user->id]);

        $this->actingAs($user)->withSession(['tenant_id' => $this->tenant->id])
            ->post(route('tenant.clientes.pacotes.store', $this->cliente), ['pacote_id' => $this->pacote->id])
            ->assertForbidden();
        $this->assertSame(0, ClientePacote::count());
    }
}
