<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppConexaoPorCodigoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();

        config([
            'services.evolution.url' => 'https://evolution.example.test',
            'services.evolution.key' => 'test-key',
        ]);
    }

    private function tenant(array $overrides = []): Tenant
    {
        return Tenant::create(array_merge([
            'nome' => 'Barbearia Código',
            'slug' => 'barbearia-codigo-'.uniqid(),
            'tipo_servico' => 'barbeiro',
            'evolution_instance' => 'instancia-codigo',
            'webhook_token' => str_repeat('a', 64),
            'ativo' => true,
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ], $overrides));
    }

    private function comoAdmin(Tenant $tenant, string $papel = 'admin'): static
    {
        $user = User::factory()->create();
        $tenant->users()->attach($user->id, ['papel' => $papel]);

        return $this->actingAs($user)->withSession(['tenant_id' => $tenant->id]);
    }

    private function fakeEvolution(string $estado, array $connect): void
    {
        Http::fake([
            'evolution.example.test/instance/fetchInstances*' => Http::response([
                ['name' => 'instancia-codigo', 'connectionStatus' => $estado],
            ]),
            'evolution.example.test/webhook/set/*' => Http::response(['ok' => true]),
            'evolution.example.test/instance/connect/*' => Http::response($connect),
        ]);
    }

    public function test_gera_codigo_formatado_com_o_numero_normalizado(): void
    {
        $this->fakeEvolution('close', ['pairingCode' => 'wzyeh1yy', 'code' => '2@abc']);
        $tenant = $this->tenant();

        $this->comoAdmin($tenant)
            ->postJson(route('tenant.whatsapp.codigo'), ['telefone' => '(54) 99999-1234'])
            ->assertOk()
            ->assertExactJson(['codigo' => 'WZYE-H1YY']);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/instance/connect/instancia-codigo')
            && str_contains($request->url(), 'number=5554999991234'));
    }

    public function test_numero_invalido_nao_chama_a_evolution(): void
    {
        Http::fake();
        $tenant = $this->tenant();

        $this->comoAdmin($tenant)
            ->postJson(route('tenant.whatsapp.codigo'), ['telefone' => '1234'])
            ->assertStatus(422)
            ->assertJsonPath('erro', 'Digite o número do WhatsApp com DDD, por exemplo (54) 99999-9999.');

        Http::assertNothingSent();
    }

    public function test_ja_conectado_avisa_sem_gerar_codigo(): void
    {
        $this->fakeEvolution('open', ['pairingCode' => 'NAOUSAR1']);
        $tenant = $this->tenant();

        $this->comoAdmin($tenant)
            ->postJson(route('tenant.whatsapp.codigo'), ['telefone' => '54999991234'])
            ->assertOk()
            ->assertExactJson(['connected' => true]);

        $this->assertTrue($tenant->fresh()->whatsapp_conectado);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/instance/connect/'));
    }

    public function test_sem_codigo_da_evolution_devolve_erro_amigavel(): void
    {
        $this->fakeEvolution('close', ['count' => 1]);
        $tenant = $this->tenant();

        $this->comoAdmin($tenant)
            ->postJson(route('tenant.whatsapp.codigo'), ['telefone' => '54999991234'])
            ->assertStatus(503)
            ->assertJsonPath('erro', 'O WhatsApp não gerou o código agora. Aguarde alguns segundos e tente de novo, ou use o QR Code.');
    }

    public function test_evolution_fora_do_ar_devolve_erro_operacional(): void
    {
        config(['services.evolution.url' => '']);
        $tenant = $this->tenant();

        $this->comoAdmin($tenant)
            ->postJson(route('tenant.whatsapp.codigo'), ['telefone' => '54999991234'])
            ->assertStatus(503)
            ->assertJsonPath('erro', 'Não foi possível conectar ao WhatsApp agora. Tente novamente em alguns minutos.');
    }

    public function test_atendente_nao_pode_gerar_codigo(): void
    {
        Http::fake();
        $tenant = $this->tenant();

        $this->comoAdmin($tenant, 'atendente')
            ->postJson(route('tenant.whatsapp.codigo'), ['telefone' => '54999991234'])
            ->assertForbidden();

        Http::assertNothingSent();
    }
}
