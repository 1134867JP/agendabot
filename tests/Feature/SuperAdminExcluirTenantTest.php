<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SuperAdminExcluirTenantTest extends TestCase
{
    use RefreshDatabase;

    private function tenantComDados(string $slug, User $dono): Tenant
    {
        $tenant = Tenant::create([
            'nome' => "Arena {$slug}", 'slug' => $slug, 'tipo_servico' => 'quadra', 'ativo' => true,
            'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(3),
        ]);
        $tenant->users()->attach($dono->id, ['papel' => 'admin']);
        $cliente = Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Cliente', 'telefone' => '5554999990000']);
        $quadra = $tenant->recursos()->create(['nome' => 'Quadra 1', 'duracao_padrao_minutos' => 60, 'ativo' => true]);
        Agendamento::create([
            'tenant_id' => $tenant->id, 'recurso_id' => $quadra->id, 'cliente_id' => $cliente->id,
            'cliente_nome' => 'Cliente', 'cliente_telefone' => '5554999990000',
            'inicio' => now(), 'fim' => now()->addHour(), 'data_hora' => now(), 'duracao_minutos' => 60,
            'status' => 'confirmado', 'origem' => 'manual',
        ]);
        $conversa = Conversa::create(['tenant_id' => $tenant->id, 'telefone_cliente' => '5554999990000']);
        $conversa->mensagens()->create(['remetente' => 'cliente', 'conteudo' => 'Oi']);

        return $tenant;
    }

    public function test_exclui_estabelecimento_com_agendamentos_conversas_e_o_login_do_dono(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $dono = User::factory()->create(['email' => 'dono@arena.com']);
        $tenant = $this->tenantComDados('arena-alfa', $dono);

        $this->actingAs($superAdmin)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('superadmin.tenants.destroy', $tenant))
            ->assertRedirect(route('superadmin.tenants.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('tenants', ['id' => $tenant->id]);
        $this->assertSame(0, DB::table('agendamentos')->where('tenant_id', $tenant->id)->count());
        $this->assertSame(0, DB::table('conversas')->where('tenant_id', $tenant->id)->count());
        $this->assertSame(0, DB::table('mensagens')->count());
        $this->assertDatabaseMissing('users', ['email' => 'dono@arena.com']);
        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);
    }

    public function test_quem_tambem_atende_outro_estabelecimento_continua_com_o_login(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $dono = User::factory()->create();
        $alfa = $this->tenantComDados('arena-alfa', $dono);
        $beta = $this->tenantComDados('arena-beta', $dono);

        $this->actingAs($superAdmin)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('superadmin.tenants.destroy', $alfa))
            ->assertRedirect();

        $this->assertDatabaseHas('users', ['id' => $dono->id]);
        $this->assertSame(1, DB::table('agendamentos')->where('tenant_id', $beta->id)->count());
        $this->assertSame(1, DB::table('conversas')->where('tenant_id', $beta->id)->count());
    }
}
