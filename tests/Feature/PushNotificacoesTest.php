<?php

namespace Tests\Feature;

use App\Jobs\EnviarPushJob;
use App\Models\Agendamento;
use App\Models\AgendamentoSerie;
use App\Models\Conversa;
use App\Models\Profissional;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Push\PushService;
use App\Services\SerieAgendamentoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Mockery\MockInterface;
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

    /** Chaves com o tamanho real (P-256 sem compressão e segredo de 16 bytes). */
    private const P256DH = 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM';

    private const AUTH = 'tBHItJI5svbpez7KI4CCXg';

    private function inscrever(User $user, string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): PushSubscription
    {
        return PushSubscription::create([
            'user_id' => $user->id, 'tenant_id' => $this->tenant->id, 'endpoint' => $endpoint,
            'endpoint_hash' => PushSubscription::hashDoEndpoint($endpoint), 'p256dh' => 'k', 'auth' => 'a',
        ]);
    }

    private function serie(): int
    {
        return AgendamentoSerie::create([
            'tenant_id' => $this->tenant->id, 'hora' => '10:00', 'modelo' => [], 'proxima_data' => now()->addWeeks(4)->toDateString(),
        ])->id;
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
            'keys' => ['p256dh' => self::P256DH, 'auth' => self::AUTH],
        ])->assertOk();

        $this->assertDatabaseHas('push_subscriptions', ['user_id' => $this->dono->id, 'tenant_id' => $this->tenant->id, 'auth' => self::AUTH]);

        $sessao->deleteJson(route('tenant.push.cancelar'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/xyz'])->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_rejeita_endpoint_sem_https(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->postJson(route('tenant.push.inscrever'), [
                'endpoint' => 'http://interno.local/push',
                'keys' => ['p256dh' => self::P256DH, 'auth' => self::AUTH],
            ])->assertUnprocessable();
    }

    public function test_rejeita_endpoint_fora_dos_servicos_de_push(): void
    {
        foreach (['https://interno.local/push', 'https://fcm.googleapis.com.evil.com/x', 'https://fcm.googleapis.com:8443/x', 'https://user@fcm.googleapis.com/x'] as $endpoint) {
            $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
                ->postJson(route('tenant.push.inscrever'), [
                    'endpoint' => $endpoint,
                    'keys' => ['p256dh' => self::P256DH, 'auth' => self::AUTH],
                ])->assertUnprocessable();
        }

        foreach (['https://updates.push.services.mozilla.com/wpush/v2/x', 'https://web.push.apple.com/x', 'https://wns2-par02p.notify.windows.com/w/?token=x'] as $endpoint) {
            $this->assertTrue(PushSubscription::endpointPermitido($endpoint), $endpoint);
        }
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_rejeita_chaves_com_tamanho_errado(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->postJson(route('tenant.push.inscrever'), [
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/xyz',
                'keys' => ['p256dh' => 'chave', 'auth' => 'segredo'],
            ])->assertUnprocessable()->assertJson(['message' => 'Inscrição inválida.']);
    }

    public function test_acesso_de_suporte_nao_inscreve_aparelho(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id, 'impersonando_tenant_id' => $this->tenant->id])
            ->postJson(route('tenant.push.inscrever'), [
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/xyz',
                'keys' => ['p256dh' => self::P256DH, 'auth' => self::AUTH],
            ])->assertForbidden();

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_envia_teste_para_o_proprio_aparelho(): void
    {
        $inscricao = $this->inscrever($this->dono);
        $this->mock(PushService::class, fn (MockInterface $m) => $m->shouldReceive('enviarTeste')
            ->once()->withArgs(fn ($sub) => $sub->is($inscricao))->andReturn('enviado'));

        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->postJson(route('tenant.push.teste'), ['endpoint' => $inscricao->endpoint])
            ->assertOk()->assertJson(['enviado' => true]);
    }

    public function test_teste_sem_inscricao_ou_expirado(): void
    {
        $sessao = $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id]);

        $sessao->postJson(route('tenant.push.teste'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/nada'])
            ->assertNotFound();

        // Aparelho de outra pessoa não serve.
        $outro = User::factory()->create();
        $this->tenant->users()->attach($outro->id, ['papel' => 'operador']);
        $deOutro = $this->inscrever($outro, 'https://fcm.googleapis.com/fcm/send/outro');
        $sessao->postJson(route('tenant.push.teste'), ['endpoint' => $deOutro->endpoint])->assertNotFound();

        $meu = $this->inscrever($this->dono);
        $this->mock(PushService::class, fn (MockInterface $m) => $m->shouldReceive('enviarTeste')->andReturn('expirado', 'falhou'));
        $sessao->postJson(route('tenant.push.teste'), ['endpoint' => $meu->endpoint])->assertStatus(410);
        $sessao->postJson(route('tenant.push.teste'), ['endpoint' => $meu->endpoint])->assertStatus(502);
    }

    public function test_agendamento_pelo_bot_dispara_push(): void
    {
        Bus::fake([EnviarPushJob::class]);

        $this->agendamento();

        Bus::assertDispatched(EnviarPushJob::class, fn (EnviarPushJob $job) => $job->tenantId === $this->tenant->id
            && $job->notificacao['title'] === 'Novo agendamento'
            && str_contains($job->notificacao['body'], 'Ana'));
    }

    public function test_agendamento_no_painel_avisa_a_equipe_menos_quem_marcou(): void
    {
        Bus::fake([EnviarPushJob::class]);
        $this->actingAs($this->dono);

        $this->agendamento(['origem' => 'manual']);

        Bus::assertDispatched(EnviarPushJob::class, fn (EnviarPushJob $job) => $job->autorId === $this->dono->id
            && str_contains($job->notificacao['body'], 'pelo painel'));

        $recepcao = User::factory()->create();
        $this->tenant->users()->attach($recepcao->id, ['papel' => 'operador']);
        $this->inscrever($this->dono, 'https://fcm.googleapis.com/fcm/send/dono');
        $this->inscrever($recepcao, 'https://fcm.googleapis.com/fcm/send/recepcao');

        $destinatarios = app(PushService::class)->destinatarios($this->tenant->id, null, $this->dono->id);
        $this->assertSame([$recepcao->id], $destinatarios->pluck('user_id')->all());
    }

    public function test_teste_do_bot_e_horario_fixo_nao_avisam(): void
    {
        Bus::fake([EnviarPushJob::class]);

        $this->agendamento(['origem' => 'teste_ia']);
        $this->agendamento(['origem' => 'manual', 'cliente_nome' => 'Bia', 'inicio' => now()->addDays(2)->setTime(10, 0), 'fim' => now()->addDays(2)->setTime(10, 30), 'serie_id' => $this->serie()]);

        Bus::assertNotDispatched(EnviarPushJob::class);
    }

    public function test_remarcacao_avisa(): void
    {
        $agendamento = $this->agendamento();
        Bus::fake([EnviarPushJob::class]);

        $agendamento->update(['inicio' => now()->addDays(3)->setTime(15, 0), 'fim' => now()->addDays(3)->setTime(15, 30)]);

        Bus::assertDispatched(EnviarPushJob::class, fn (EnviarPushJob $job) => $job->notificacao['title'] === 'Horário remarcado'
            && str_contains($job->notificacao['body'], 'Ana mudou para'));

        Bus::fake([EnviarPushJob::class]);
        $agendamento->update(['observacoes' => 'Traz o cartão']);
        Bus::assertNotDispatched(EnviarPushJob::class);
    }

    public function test_cancelar_horario_fixo_daqui_em_diante_avisa_uma_vez(): void
    {
        $serie = $this->serie();
        $ocorrencias = collect([1, 2, 3])->map(fn (int $semana) => $this->agendamento([
            'origem' => 'manual', 'serie_id' => $serie,
            'inicio' => now()->addWeeks($semana)->setTime(10, 0), 'fim' => now()->addWeeks($semana)->setTime(10, 30),
        ]));
        Bus::fake([EnviarPushJob::class]);

        $canceladas = app(SerieAgendamentoService::class)->cancelarDaquiEmDiante($ocorrencias->first());

        $this->assertSame(3, $canceladas);
        Bus::assertDispatchedTimes(EnviarPushJob::class, 1);
    }

    public function test_silencio_em_lote(): void
    {
        $agendamento = $this->agendamento();
        Bus::fake([EnviarPushJob::class]);

        Agendamento::semAvisoNoCelular(fn () => $agendamento->update(['status' => 'cancelado']));

        Bus::assertNotDispatched(EnviarPushJob::class);
    }

    public function test_sem_chaves_vapid_nada_e_enviado(): void
    {
        config(['services.webpush.public_key' => null]);
        Bus::fake([EnviarPushJob::class]);

        $this->agendamento();

        Bus::assertNotDispatched(EnviarPushJob::class);
    }

    public function test_cancelamento_avisa_a_equipe_menos_quem_cancelou(): void
    {
        $doCliente = $this->agendamento(['origem' => 'manual']);
        Bus::fake([EnviarPushJob::class]);
        $doCliente->update(['status' => 'cancelado']);

        Bus::assertDispatched(EnviarPushJob::class, fn ($job) => $job->notificacao['title'] === 'Agendamento cancelado pelo cliente'
            && $job->autorId === null);

        $peloPainel = $this->agendamento(['origem' => 'manual', 'cliente_nome' => 'Bia', 'inicio' => now()->addDays(2)->setTime(10, 0), 'fim' => now()->addDays(2)->setTime(10, 30)]);
        Bus::fake([EnviarPushJob::class]);
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->patch(route('tenant.agendamentos.cancelar', $peloPainel));

        Bus::assertDispatched(EnviarPushJob::class, fn ($job) => $job->notificacao['title'] === 'Agendamento cancelado'
            && $job->autorId === $this->dono->id);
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

        $this->inscrever($this->dono, 'https://fcm.googleapis.com/fcm/send/dono');
        $this->inscrever($profUser, 'https://fcm.googleapis.com/fcm/send/pedro');

        $push = app(PushService::class);
        $this->assertCount(2, $push->destinatarios($this->tenant->id, $prof->id));
        $this->assertCount(1, $push->destinatarios($this->tenant->id, $outro->id));
        $this->assertCount(1, $push->destinatarios($this->tenant->id, null));
    }

    public function test_membro_com_acesso_suspenso_nao_recebe(): void
    {
        $recepcao = User::factory()->create();
        $this->tenant->users()->attach($recepcao->id, ['papel' => 'operador', 'ativo' => false]);
        $this->inscrever($recepcao, 'https://fcm.googleapis.com/fcm/send/recepcao');

        $this->assertCount(0, app(PushService::class)->destinatarios($this->tenant->id, null));
    }

    public function test_chave_publica_compartilhada_com_o_painel(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertInertia(fn ($page) => $page->where('pushPublicKey', 'BPublicaDeTeste'));

        // No Perfil vale o estabelecimento da sessão; no acesso de suporte, nada.
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('profile.edit'))
            ->assertInertia(fn ($page) => $page->where('pushPublicKey', 'BPublicaDeTeste'));
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id, 'impersonando_tenant_id' => $this->tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertInertia(fn ($page) => $page->where('pushPublicKey', null));
    }
}
