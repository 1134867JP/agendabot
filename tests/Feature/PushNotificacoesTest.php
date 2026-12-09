<?php

namespace Tests\Feature;

use App\Jobs\EnviarPushJob;
use App\Models\Agendamento;
use App\Models\Conversa;
use App\Models\Profissional;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Push\PushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class PushNotificacoesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $dono;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.webpush.public_key' => 'BPublicaDeTeste',
            'services.webpush.private_key' => 'privadaDeTeste',
        ]);

        $this->dono = User::factory()->create();
        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Push', 'slug' => 'barbearia-push', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
        $this->tenant->users()->attach($this->dono->id, ['papel' => 'admin']);
    }

    private function inscrever(User $user, string $endpoint = 'https://push.example/abc'): PushSubscription
    {
        return PushSubscription::create([
            'user_id' => $user->id, 'tenant_id' => $this->tenant->id, 'endpoint' => $endpoint,
            'endpoint_hash' => PushSubscription::hashDoEndpoint($endpoint), 'p256dh' => 'k', 'auth' => 'a',
        ]);
    }

    private function agendamento(array $extra = []): Agendamento
    {
        return Agendamento::create([
            'tenant_id' => $this->tenant->id,
            'cliente_nome' => 'Ana',
            'cliente_telefone' => '54999990000',
            'inicio' => now()->addDay()->setTime(10, 0),
            'fim' => now()->addDay()->setTime(10, 30),
            'status' => 'confirmado',
            'origem' => 'bot',
            ...$extra,
        ]);
    }

    public function test_inscreve_e_cancela_aparelho(): void
    {
        $sessao = $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id]);

        $sessao->postJson(route('tenant.push.inscrever'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/xyz',
            'keys' => ['p256dh' => 'chave', 'auth' => 'segredo'],
        ])->assertOk();

        $this->assertDatabaseHas('push_subscriptions', ['user_id' => $this->dono->id, 'tenant_id' => $this->tenant->id, 'auth' => 'segredo']);

        $sessao->deleteJson(route('tenant.push.cancelar'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/xyz'])->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_rejeita_endpoint_sem_https(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->postJson(route('tenant.push.inscrever'), [
                'endpoint' => 'http://interno.local/push',
                'keys' => ['p256dh' => 'chave', 'auth' => 'segredo'],
            ])->assertUnprocessable();
    }

    public function test_agendamento_pelo_bot_dispara_push(): void
    {
        Bus::fake([EnviarPushJob::class]);

        $this->agendamento();

        Bus::assertDispatched(EnviarPushJob::class, fn (EnviarPushJob $job) => $job->tenantId === $this->tenant->id
            && $job->notificacao['title'] === 'Novo agendamento'
            && str_contains($job->notificacao['body'], 'Ana'));
    }

    public function test_agendamento_manual_nao_dispara_push(): void
    {
        Bus::fake([EnviarPushJob::class]);

        $this->agendamento(['origem' => 'manual']);

        Bus::assertNotDispatched(EnviarPushJob::class);
    }

    public function test_sem_chaves_vapid_nada_e_enviado(): void
    {
        config(['services.webpush.public_key' => null]);
        Bus::fake([EnviarPushJob::class]);

        $this->agendamento();

        Bus::assertNotDispatched(EnviarPushJob::class);
    }

    public function test_cancelamento_pelo_cliente_avisa_mas_pelo_painel_nao(): void
    {
        Bus::fake([EnviarPushJob::class]);
        $doCliente = $this->agendamento(['origem' => 'manual']);
        $doCliente->update(['status' => 'cancelado']);

        Bus::assertDispatched(EnviarPushJob::class, fn ($job) => $job->notificacao['title'] === 'Agendamento cancelado pelo cliente');

        Bus::fake([EnviarPushJob::class]);
        $peloPainel = $this->agendamento(['origem' => 'manual', 'cliente_nome' => 'Bia']);
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->patch(route('tenant.agendamentos.cancelar', $peloPainel));

        Bus::assertNotDispatched(EnviarPushJob::class);
    }

    public function test_pedido_de_atendente_dispara_push(): void
    {
        Bus::fake([EnviarPushJob::class]);
        $conversa = Conversa::create(['tenant_id' => $this->tenant->id, 'telefone_cliente' => '54999990000', 'status_v2' => 'aguardando_humano']);

        app(PushService::class)->pediuAtendente($conversa);

        Bus::assertDispatched(EnviarPushJob::class, fn ($job) => $job->notificacao['tag'] === "conversa-{$conversa->id}");
    }

    public function test_profissional_so_recebe_da_propria_agenda(): void
    {
        $profUser = User::factory()->create();
        $this->tenant->users()->attach($profUser->id, ['papel' => 'profissional']);
        $prof = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Pedro', 'ativo' => true, 'user_id' => $profUser->id]);
        $outro = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Lucas', 'ativo' => true]);

        $this->inscrever($this->dono, 'https://push.example/dono');
        $this->inscrever($profUser, 'https://push.example/pedro');

        $push = app(PushService::class);
        $this->assertCount(2, $push->destinatarios($this->tenant->id, $prof->id));
        $this->assertCount(1, $push->destinatarios($this->tenant->id, $outro->id));
        $this->assertCount(1, $push->destinatarios($this->tenant->id, null));
    }

    public function test_membro_com_acesso_suspenso_nao_recebe(): void
    {
        $recepcao = User::factory()->create();
        $this->tenant->users()->attach($recepcao->id, ['papel' => 'operador', 'ativo' => false]);
        $this->inscrever($recepcao, 'https://push.example/recepcao');

        $this->assertCount(0, app(PushService::class)->destinatarios($this->tenant->id, null));
    }

    public function test_chave_publica_compartilhada_com_o_painel(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertInertia(fn ($page) => $page->where('pushPublicKey', 'BPublicaDeTeste'));
    }
}
