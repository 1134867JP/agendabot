<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardAgendaHojeTest extends TestCase
{
    use RefreshDatabase;

    public function test_tela_hoje_lista_os_atendimentos_do_dia_no_fuso_do_estabelecimento(): void
    {
        // 12:00 em São Paulo (15:00 UTC).
        $this->travelTo(Carbon::parse('2026-03-10 12:00:00', 'America/Sao_Paulo'));

        $user = User::factory()->create();
        $tenant = Tenant::create([
            'nome' => 'Barbearia Teste',
            'slug' => 'barbearia-hoje',
            'tipo_servico' => 'barbeiro',
            'timezone' => 'America/Sao_Paulo',
            'ativo' => true,
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        $tenant->users()->attach($user->id, ['papel' => 'admin', 'ativo' => true]);

        $criar = fn (string $nome, string $inicioSp, string $status = 'confirmado') => Agendamento::create([
            'tenant_id' => $tenant->id,
            'cliente_nome' => $nome,
            'cliente_telefone' => '5554999990000',
            'inicio' => Carbon::parse($inicioSp, 'America/Sao_Paulo'),
            'fim' => Carbon::parse($inicioSp, 'America/Sao_Paulo')->addMinutes(30),
            'status' => $status,
            'origem' => 'manual',
        ]);

        $criar('Tarde', '2026-03-10 15:00');
        $criar('Manhã', '2026-03-10 09:00', 'concluido');
        $criar('Agora', '2026-03-10 11:45');
        $criar('Cancelado', '2026-03-10 10:00', 'cancelado');
        $criar('Ontem', '2026-03-09 16:00');
        // 22:30 em SP já é dia 11 em UTC: continua sendo "hoje" para o estabelecimento.
        $criar('Noite', '2026-03-10 22:30');
        $criar('Amanhã', '2026-03-11 09:00');

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Dashboard')
                ->has('agenda_hoje', 4)
                ->where('agenda_hoje.0.cliente_nome', 'Manhã')
                ->where('agenda_hoje.0.hora_inicio', '09:00')
                ->where('agenda_hoje.0.ja_passou', true)
                ->where('agenda_hoje.1.cliente_nome', 'Agora')
                ->where('agenda_hoje.1.ja_comecou', true)
                ->where('agenda_hoje.1.ja_passou', false)
                ->where('agenda_hoje.2.cliente_nome', 'Tarde')
                ->where('agenda_hoje.2.ja_comecou', false)
                ->where('agenda_hoje.3.cliente_nome', 'Noite')
                ->where('agenda_hoje.3.hora_inicio', '22:30')
            );
    }
}
