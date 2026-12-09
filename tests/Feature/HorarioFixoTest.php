<?php

namespace Tests\Feature;

use App\Jobs\GerarOcorrenciasSeriesJob;
use App\Models\Agendamento;
use App\Models\AgendamentoSerie;
use App\Models\Profissional;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SerieAgendamentoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HorarioFixoTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    private Profissional $profissional;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00', 'America/Sao_Paulo')); // segunda

        $this->user = User::factory()->create();
        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Fixa',
            'slug' => 'barbearia-fixa',
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        $this->tenant->users()->attach($this->user->id, ['papel' => 'admin']);

        $this->profissional = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'João', 'ativo' => true]);
        foreach ([1, 2, 3, 4, 5, 6] as $dia) {
            $this->profissional->horarios()->create([
                'dia_semana' => $dia, 'hora_inicio' => '08:00', 'hora_fim' => '19:00', 'duracao_slot' => 30,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function painel()
    {
        return $this->actingAs($this->user)->withSession(['tenant_id' => $this->tenant->id]);
    }

    private function criarSerie(array $extra = [])
    {
        return $this->painel()->post(route('tenant.agendamentos.store'), [
            'profissional_id' => $this->profissional->id,
            'cliente_nome' => 'Carlos Mensalista',
            'cliente_telefone' => '54999990000',
            'inicio' => '2026-12-11 14:00:00', // sexta
            'fim' => '2026-12-11 14:30:00',
            ...$extra,
        ]);
    }

    public function test_cria_horario_fixo_com_numero_de_repeticoes(): void
    {
        $this->criarSerie(['repetir' => 'semanal', 'repeticoes' => 4])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Horário fixo criado: 4 agendamentos na agenda.');

        $serie = AgendamentoSerie::sole();
        $this->assertSame('14:00', $serie->hora);
        $this->assertNull($serie->proxima_data);

        $datas = Agendamento::where('serie_id', $serie->id)->orderBy('inicio')->get()
            ->map(fn ($a) => $a->inicio->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->all();
        $this->assertSame(['2026-12-11 14:00', '2026-12-18 14:00', '2026-12-25 14:00', '2027-01-01 14:00'], $datas);
    }

    public function test_quinzenal_pula_uma_semana(): void
    {
        $this->criarSerie(['repetir' => 'quinzenal', 'repeticoes' => 3])->assertSessionHasNoErrors();

        $datas = Agendamento::orderBy('inicio')->get()
            ->map(fn ($a) => $a->inicio->setTimezone('America/Sao_Paulo')->format('Y-m-d'))->all();
        $this->assertSame(['2026-12-11', '2026-12-25', '2027-01-08'], $datas);
    }

    public function test_data_em_conflito_e_pulada_e_informada(): void
    {
        Agendamento::create([
            'tenant_id' => $this->tenant->id,
            'profissional_id' => $this->profissional->id,
            'cliente_nome' => 'Outro',
            'cliente_telefone' => '54988887777',
            'inicio' => Carbon::parse('2026-12-18 14:00', 'America/Sao_Paulo'),
            'fim' => Carbon::parse('2026-12-18 14:30', 'America/Sao_Paulo'),
            'data_hora' => Carbon::parse('2026-12-18 14:00', 'America/Sao_Paulo'),
            'duracao_minutos' => 30,
            'status' => 'confirmado',
        ]);

        $this->criarSerie(['repetir' => 'semanal', 'repeticoes' => 3])
            ->assertSessionHas('success', 'Horário fixo criado: 2 agendamentos na agenda. Datas puladas por conflito ou fora do expediente: 18/12.');

        $this->assertSame(2, Agendamento::where('cliente_nome', 'Carlos Mensalista')->count());
    }

    public function test_primeiro_horario_em_conflito_nao_cria_nada(): void
    {
        Agendamento::create([
            'tenant_id' => $this->tenant->id,
            'profissional_id' => $this->profissional->id,
            'cliente_nome' => 'Outro',
            'cliente_telefone' => '54988887777',
            'inicio' => Carbon::parse('2026-12-11 14:00', 'America/Sao_Paulo'),
            'fim' => Carbon::parse('2026-12-11 14:30', 'America/Sao_Paulo'),
            'data_hora' => Carbon::parse('2026-12-11 14:00', 'America/Sao_Paulo'),
            'duracao_minutos' => 30,
            'status' => 'confirmado',
        ]);

        $this->criarSerie(['repetir' => 'semanal'])->assertSessionHasErrors('inicio');
        $this->assertSame(0, AgendamentoSerie::count());
    }

    public function test_sem_fim_gera_ate_o_horizonte_e_job_estende(): void
    {
        $this->criarSerie(['repetir' => 'semanal'])->assertSessionHasNoErrors();

        // De 11/12 até 07/12 + 8 semanas (01/02): 11/12 … 29/01 = 8 sextas.
        $this->assertSame(8, Agendamento::count());
        $serie = AgendamentoSerie::sole();
        $this->assertSame('2027-02-05', $serie->proxima_data->toDateString());

        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00', 'America/Sao_Paulo'));
        (new GerarOcorrenciasSeriesJob)->handle(app(SerieAgendamentoService::class));

        $this->assertSame(10, Agendamento::count());
        $this->assertSame('2027-02-19', $serie->fresh()->proxima_data->toDateString());
    }

    public function test_ignora_antecedencia_maxima_nas_ocorrencias_seguintes(): void
    {
        $this->tenant->update(['configuracoes' => ['regras_agendamento' => ['antecedencia_maxima_dias' => 10]]]);

        $this->criarSerie(['repetir' => 'semanal', 'repeticoes' => 4])->assertSessionHasNoErrors();

        $this->assertSame(4, Agendamento::count());
    }

    public function test_cancelar_serie_cancela_daqui_em_diante(): void
    {
        $this->criarSerie(['repetir' => 'semanal', 'repeticoes' => 4]);
        $segunda = Agendamento::orderBy('inicio')->skip(1)->first();

        $this->painel()->patch(route('tenant.agendamentos.cancelar', $segunda), ['escopo' => 'serie'])
            ->assertSessionHas('success', 'Horário fixo encerrado: 3 agendamentos cancelados.');

        $status = Agendamento::orderBy('inicio')->pluck('status')->all();
        $this->assertSame(['confirmado', 'cancelado', 'cancelado', 'cancelado'], $status);
        $this->assertFalse(AgendamentoSerie::sole()->ativa);
    }

    public function test_cancelar_so_esta_mantem_a_serie(): void
    {
        $this->criarSerie(['repetir' => 'semanal', 'repeticoes' => 3]);
        $primeira = Agendamento::orderBy('inicio')->first();

        $this->painel()->patch(route('tenant.agendamentos.cancelar', $primeira))
            ->assertSessionHas('success', 'Agendamento cancelado.');

        $this->assertSame(1, Agendamento::where('status', 'cancelado')->count());
        $this->assertTrue(AgendamentoSerie::sole()->ativa);
    }

    public function test_nao_cancela_serie_de_outro_estabelecimento(): void
    {
        $this->criarSerie(['repetir' => 'semanal', 'repeticoes' => 2]);
        $agendamento = Agendamento::first();

        $intruso = User::factory()->create();
        $outro = Tenant::create([
            'nome' => 'Outro', 'slug' => 'outro-fixo', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
        $outro->users()->attach($intruso->id, ['papel' => 'admin']);

        $this->actingAs($intruso)->withSession(['tenant_id' => $outro->id])
            ->patch(route('tenant.agendamentos.cancelar', $agendamento), ['escopo' => 'serie'])
            ->assertForbidden();

        $this->assertSame(0, Agendamento::where('status', 'cancelado')->count());
    }

    public function test_agenda_informa_serie_do_agendamento(): void
    {
        $this->criarSerie(['repetir' => 'semanal', 'repeticoes' => 2]);

        $resposta = $this->painel()->getJson(route('tenant.agenda.disponibilidade', [
            'profissional_id' => $this->profissional->id,
            'data_inicio' => '2026-12-07',
            'data_fim' => '2026-12-20',
        ]))->assertOk();

        $this->assertNotNull(collect($resposta->json())->firstWhere('tipo', 'agendamento')['serie_id']);
    }
}
