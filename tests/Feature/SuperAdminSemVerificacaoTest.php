<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * O super admin é criado pelo seeder (SUPERADMIN_EMAIL), não pelo cadastro, e
 * nunca recebeu o link de verificação. Ao entrar no painel de um
 * estabelecimento ele caía em "Verifique seu e-mail".
 */
class SuperAdminSemVerificacaoTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(): Tenant
    {
        return Tenant::create([
            'nome' => 'Barbearia', 'slug' => 'barbearia-sa', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
    }

    public function test_super_admin_sem_email_verificado_entra_no_estabelecimento(): void
    {
        $this->withoutVite();
        $superAdmin = User::factory()->unverified()->create(['is_super_admin' => true]);
        $tenant = $this->tenant();

        $this->actingAs($superAdmin)
            ->post(route('superadmin.tenants.impersonar', $tenant))
            ->assertRedirect(route('tenant.dashboard'));

        $this->actingAs($superAdmin)
            ->get(route('tenant.dashboard'))
            ->assertOk();
    }

    public function test_dono_sem_email_verificado_continua_tendo_que_verificar(): void
    {
        $dono = User::factory()->unverified()->create();
        $tenant = $this->tenant();
        $tenant->users()->attach($dono->id, ['papel' => 'admin']);

        $this->actingAs($dono)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_seeder_cria_super_admin_ja_verificado(): void
    {
        $variaveis = ['SUPERADMIN_EMAIL' => 'dono-da-plataforma@exemplo.com', 'SUPERADMIN_PASSWORD' => 'senha-bem-comprida-123'];
        foreach ($variaveis as $nome => $valor) {
            putenv("{$nome}={$valor}");
            $_ENV[$nome] = $_SERVER[$nome] = $valor;
        }
        try {
            $this->seed(SuperAdminSeeder::class);
        } finally {
            foreach (array_keys($variaveis) as $nome) {
                putenv($nome);
                unset($_ENV[$nome], $_SERVER[$nome]);
            }
        }

        $this->assertNotNull(User::where('email', 'dono-da-plataforma@exemplo.com')->value('email_verified_at'));
    }
}
