<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClienteResumoTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_ficha_conta_so_o_que_ja_aconteceu_e_mostra_o_proximo_horario(): void
    {
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-10-14 10:00:00', 'America/Sao_Paulo'));

        $tenant = Tenant::create([
            'nome' => 'Barbearia', 'slug' => 'barbearia-resumo', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
        $user = User::factory()->create();
        $tenant->users()->attach($user->id, ['papel' => 'admin']);
        $cliente = Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Mariana', 'telefone' => '5551999990000']);

        $marcar = fn (string $quando, array $extra = []) => Agendamento::create(array_merge([
            'tenant_id' => $tenant->id, 'cliente_id' => $cliente->id,
            'cliente_nome' => 'Mariana', 'cliente_telefone' => '5551999990000',
            'inicio' => $i = Carbon::parse($quando, 'America/Sao_Paulo'), 'fim' => $i->copy()->addMinutes(30),
            'data_hora' => $i, 'duracao_minutos' => 30, 'status' => 'confirmado', 'origem' => 'manual',
            'valor_total' => 40,
        ], $extra));

        $marcar('2026-10-01 09:00');                                  // veio, sem marcar "Atendido"
        $marcar('2026-10-07 09:00', ['status' => 'concluido']);       // veio
        $marcar('2026-10-10 09:00', ['no_show' => true]);             // faltou
        $marcar('2026-10-12 09:00', ['status' => 'cancelado']);       // não conta
        $marcar('2026-10-20 15:30');                                  // próximo
        $marcar('2026-10-28 15:30');

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.clientes.show', $cliente))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('resumo.realizados', 2)
                ->where('resumo.faltas', 1)
                ->where('resumo.gasto', 80)
                ->where('resumo.ultima_visita', fn ($v) => Carbon::parse($v)->equalTo(Carbon::parse('2026-10-07 09:00', 'America/Sao_Paulo')))
                ->where('resumo.proximo.inicio', fn ($v) => Carbon::parse($v)->equalTo(Carbon::parse('2026-10-20 15:30', 'America/Sao_Paulo'))));
    }
}
