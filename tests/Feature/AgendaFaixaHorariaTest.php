<?php

namespace Tests\Feature;

use App\Http\Controllers\Tenant\AgendaController;
use App\Models\Profissional;
use App\Models\Recurso;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AgendaFaixaHorariaTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $tipo = 'barbeiro'): Tenant
    {
        return Tenant::create([
            'nome' => 'Teste', 'slug' => 'teste-'.uniqid(), 'tipo_servico' => $tipo, 'ativo' => true,
            'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
    }

    public function test_sem_horarios_cadastrados_usa_7_as_21(): void
    {
        $this->assertSame(['inicio' => 7, 'fim' => 21], AgendaController::faixaHoraria($this->tenant()));
    }

    public function test_usa_o_expediente_dos_profissionais_ativos_com_uma_hora_de_folga(): void
    {
        $tenant = $this->tenant();
        $joao = Profissional::create(['tenant_id' => $tenant->id, 'nome' => 'João', 'ativo' => true]);
        $joao->horarios()->create(['dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fim' => '19:00']);
        $joao->horarios()->create(['dia_semana' => 6, 'hora_inicio' => '08:30', 'hora_fim' => '13:00']);
        // Inativo não conta.
        $inativo = Profissional::create(['tenant_id' => $tenant->id, 'nome' => 'Ex', 'ativo' => false]);
        $inativo->horarios()->create(['dia_semana' => 1, 'hora_inicio' => '05:00', 'hora_fim' => '23:00']);

        $this->assertSame(['inicio' => 7, 'fim' => 20], AgendaController::faixaHoraria($tenant));
    }

    public function test_quadra_que_fecha_a_meia_noite_mostra_ate_24h(): void
    {
        $tenant = $this->tenant('quadra');
        $quadra = Recurso::create(['tenant_id' => $tenant->id, 'nome' => 'Quadra 1', 'duracao_padrao_minutos' => 60, 'ativo' => true]);
        $quadra->horariosFuncionamento()->create(['dia_semana' => 5, 'abertura' => '17:00', 'fechamento' => '00:00']);
        $quadra->horariosFuncionamento()->create(['dia_semana' => 6, 'abertura' => '07:00', 'fechamento' => '22:30']);

        $this->assertSame(['inicio' => 6, 'fim' => 24], AgendaController::faixaHoraria($tenant));
    }

    public function test_pagina_da_agenda_recebe_a_faixa(): void
    {
        $tenant = $this->tenant();
        $user = User::factory()->create();
        $tenant->users()->attach($user->id, ['papel' => 'admin']);
        $p = Profissional::create(['tenant_id' => $tenant->id, 'nome' => 'Ana', 'ativo' => true]);
        $p->horarios()->create(['dia_semana' => 2, 'hora_inicio' => '10:00', 'hora_fim' => '22:00']);

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.agenda'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('faixa_horaria.inicio', 9)
                ->where('faixa_horaria.fim', 23));
    }

    public function test_expediente_traz_turnos_e_pausa_dos_profissionais_ativos(): void
    {
        $tenant = $this->tenant();
        $ana = Profissional::create(['tenant_id' => $tenant->id, 'nome' => 'Ana', 'ativo' => true]);
        $ana->horarios()->create([
            'dia_semana' => 2, 'hora_inicio' => '09:00:00', 'hora_fim' => '18:00:00',
            'intervalo_inicio' => '12:00:00', 'intervalo_fim' => '13:00:00',
        ]);
        $ex = Profissional::create(['tenant_id' => $tenant->id, 'nome' => 'Ex', 'ativo' => false]);
        $ex->horarios()->create(['dia_semana' => 2, 'hora_inicio' => '08:00', 'hora_fim' => '20:00']);

        $this->assertSame([[
            'tipo' => 'profissional', 'id' => $ana->id, 'dia_semana' => 2,
            'inicio' => '09:00', 'fim' => '18:00', 'pausa_inicio' => '12:00', 'pausa_fim' => '13:00',
        ]], AgendaController::expediente($tenant));
    }

    public function test_expediente_no_modo_por_espaco_usa_horario_dos_recursos(): void
    {
        $tenant = $this->tenant('quadra');
        $tenant->update(['configuracoes' => ['agenda' => ['modo' => 'recurso']]]);
        $quadra = Recurso::create(['tenant_id' => $tenant->id, 'nome' => 'Quadra 1', 'duracao_padrao_minutos' => 60, 'ativo' => true]);
        $quadra->horariosFuncionamento()->create(['dia_semana' => 5, 'abertura' => '17:00', 'fechamento' => '00:00']);

        $expediente = AgendaController::expediente($tenant->fresh());

        $this->assertCount(1, $expediente);
        $this->assertSame(['recurso', $quadra->id, '17:00', '00:00'], [
            $expediente[0]['tipo'], $expediente[0]['id'], $expediente[0]['inicio'], $expediente[0]['fim'],
        ]);
    }
}
