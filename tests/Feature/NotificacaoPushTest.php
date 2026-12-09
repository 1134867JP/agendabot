<?php

namespace Tests\Feature;

use App\Jobs\NotificarEquipePushJob;
use App\Models\Agendamento;
use App\Models\Profissional;
use App\Models\PushInscricao;
use App\Models\Servico;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Push\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class NotificacaoPushTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $dono;

    private string $vapidPublica;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->vapidPublica, $privada] = WebPush::gerarChavesVapid();
        config([
            'services.webpush.public_key' => $this->vapidPublica,
            'services.webpush.private_key' => $privada,
            'services.webpush.subject' => 'https://agendabot.test',
        ]);

        $this->dono = User::factory()->create();
        $this->tenant = Tenant::create([
            'nome' => 'Clínica Aviso',
            'slug' => 'clinica-aviso-push',
            'tipo_servico' => 'clinica',
            'ativo' => true,
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        $this->tenant->users()->attach($this->dono->id, ['papel' => 'admin']);
    }

    private function comoDono()
    {
        return $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id]);
    }

    /** @return array{endpoint: string, keys: array{p256dh: string, auth: string}} */
    private function inscricaoDoNavegador(string $endpoint = 'https://fcm.googleapis.com/fcm/send/aparelho-1'): array
    {
        [$publica] = WebPush::gerarChavesVapid();

        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => $publica, 'auth' => WebPush::b64e(random_bytes(16))]];
    }

    private function inscrever(User $user, string $endpoint): PushInscricao
    {
        $dados = $this->inscricaoDoNavegador($endpoint);

        return PushInscricao::create([
            'user_id' => $user->id,
            'tenant_id' => $this->tenant->id,
            'endpoint' => $endpoint,
            'endpoint_hash' => PushInscricao::hashDo($endpoint),
            'p256dh' => $dados['keys']['p256dh'],
            'auth' => $dados['keys']['auth'],
        ]);
    }

    private function agendamento(array $extra = []): Agendamento
    {
        return Agendamento::create([
            'tenant_id' => $this->tenant->id,
            'cliente_nome' => 'Lucas',
            'cliente_telefone' => '5551944440000',
            'inicio' => now()->addDay()->setTime(14, 0),
            'fim' => now()->addDay()->setTime(14, 30),
            'status' => 'agendado',
            'origem' => 'whatsapp',
            ...$extra,
        ]);
    }

    public function test_aparelho_se_inscreve_e_atualiza_sem_duplicar(): void
    {
        $dados = $this->inscricaoDoNavegador();

        $this->comoDono()->postJson(route('tenant.push.store'), [...$dados, 'dispositivo' => 'Android · Chrome'])
            ->assertOk()->assertJson(['ativo' => true]);
        $this->comoDono()->postJson(route('tenant.push.store'), $dados)->assertOk();

        $this->assertSame(1, PushInscricao::count());
        $this->assertDatabaseHas('push_inscricoes', [
            'user_id' => $this->dono->id,
            'tenant_id' => $this->tenant->id,
            'endpoint_hash' => PushInscricao::hashDo($dados['endpoint']),
        ]);
    }

    public function test_recusa_endereco_que_nao_e_servico_de_push(): void
    {
        $this->comoDono()->postJson(route('tenant.push.store'), $this->inscricaoDoNavegador('https://10.0.0.5.nip.io/hook'))
            ->assertStatus(422);
        $this->comoDono()->postJson(route('tenant.push.store'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/x',
            'keys' => ['p256dh' => 'curta', 'auth' => 'curta'],
        ])->assertStatus(422);

        $this->assertSame(0, PushInscricao::count());
    }

    public function test_sem_chaves_no_servidor_nao_inscreve_nem_mostra_o_botao(): void
    {
        config(['services.webpush.public_key' => null, 'services.webpush.private_key' => null]);

        $this->comoDono()->postJson(route('tenant.push.store'), $this->inscricaoDoNavegador())->assertStatus(503);
        $this->comoDono()->get(route('tenant.dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('pushPublicKey', null));
    }

    public function test_painel_recebe_a_chave_publica(): void
    {
        $this->comoDono()->get(route('tenant.dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('pushPublicKey', $this->vapidPublica));
    }

    public function test_desativar_remove_so_a_inscricao_da_propria_pessoa(): void
    {
        $outro = User::factory()->create();
        $this->tenant->users()->attach($outro->id, ['papel' => 'admin']);
        $this->inscrever($outro, 'https://fcm.googleapis.com/fcm/send/compartilhado');

        $this->comoDono()->deleteJson(route('tenant.push.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/compartilhado'])
            ->assertOk();
        $this->assertSame(1, PushInscricao::count());

        $this->inscrever($this->dono, 'https://fcm.googleapis.com/fcm/send/meu');
        $this->comoDono()->deleteJson(route('tenant.push.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/meu'])
            ->assertOk();
        $this->assertDatabaseMissing('push_inscricoes', ['endpoint_hash' => PushInscricao::hashDo('https://fcm.googleapis.com/fcm/send/meu')]);
    }

    public function test_teste_envia_para_este_aparelho_e_limpa_inscricao_expirada(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push('', 201)->push('', 410)]);
        $this->inscrever($this->dono, 'https://fcm.googleapis.com/fcm/send/meu');

        $this->comoDono()->postJson(route('tenant.push.teste'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/meu'])
            ->assertOk()->assertJson(['enviado' => true]);
        $this->comoDono()->postJson(route('tenant.push.teste'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/meu'])
            ->assertStatus(410);

        $this->assertSame(0, PushInscricao::count());
    }

    public function test_agendamento_novo_cancelado_e_remarcado_disparam_aviso(): void
    {
        Queue::fake();

        $agendamento = $this->agendamento();
        Queue::assertPushed(NotificarEquipePushJob::class, fn ($job) => $job->evento === NotificarEquipePushJob::NOVO && $job->agendamentoId === $agendamento->id);

        $agendamento->update(['inicio' => now()->addDays(2)->setTime(9, 0), 'fim' => now()->addDays(2)->setTime(9, 30)]);
        Queue::assertPushed(NotificarEquipePushJob::class, fn ($job) => $job->evento === NotificarEquipePushJob::REMARCADO);

        $agendamento->update(['cliente_nome' => 'Lucas Silva']);
        Queue::assertPushed(NotificarEquipePushJob::class, 2);

        $agendamento->update(['status' => 'cancelado']);
        Queue::assertPushed(NotificarEquipePushJob::class, fn ($job) => $job->evento === NotificarEquipePushJob::CANCELADO);
        Queue::assertPushed(NotificarEquipePushJob::class, 3);
    }

    public function test_simulador_e_servidor_sem_chaves_nao_disparam_aviso(): void
    {
        Queue::fake();

        $this->agendamento(['origem' => 'teste_ia']);
        config(['services.webpush.public_key' => null]);
        $this->agendamento();

        Queue::assertNotPushed(NotificarEquipePushJob::class);
    }

    public function test_aviso_vai_para_admin_e_profissional_do_horario_mas_nao_para_quem_fez(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);

        $recepcao = User::factory()->create();
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $bloqueado = User::factory()->create();
        $this->tenant->users()->attach($recepcao->id, ['papel' => 'recepcionista']);
        $this->tenant->users()->attach($ana->id, ['papel' => 'profissional']);
        $this->tenant->users()->attach($bruno->id, ['papel' => 'profissional']);
        $this->tenant->users()->attach($bloqueado->id, ['papel' => 'admin', 'ativo' => false]);
        $profissionalAna = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Ana', 'ativo' => true, 'user_id' => $ana->id]);
        Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Bruno', 'ativo' => true, 'user_id' => $bruno->id]);

        foreach (['dono' => $this->dono, 'recepcao' => $recepcao, 'ana' => $ana, 'bruno' => $bruno, 'bloqueado' => $bloqueado] as $nome => $user) {
            $this->inscrever($user, "https://fcm.googleapis.com/fcm/send/{$nome}");
        }

        $servico = Servico::create(['tenant_id' => $this->tenant->id, 'nome' => 'Fisioterapia', 'duracao_minutos' => 30, 'valor_min' => 100, 'ativo' => true]);
        $agendamento = Agendamento::withoutEvents(fn () => $this->agendamento([
            'profissional_id' => $profissionalAna->id,
            'servico_id' => $servico->id,
        ]));

        (new NotificarEquipePushJob($agendamento->id, NotificarEquipePushJob::NOVO, $recepcao->id))->handle();

        $enviados = collect(Http::recorded())->map(fn ($par) => basename($par[0]->url()))->sort()->values()->all();
        $this->assertSame(['ana', 'dono'], $enviados);
        $this->assertNotNull(PushInscricao::where('user_id', $ana->id)->value('ultimo_envio_em'));
    }

    public function test_aparelho_que_desativou_e_removido_no_envio(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 410)]);
        $this->inscrever($this->dono, 'https://fcm.googleapis.com/fcm/send/velho');
        $agendamento = Agendamento::withoutEvents(fn () => $this->agendamento());

        (new NotificarEquipePushJob($agendamento->id, NotificarEquipePushJob::CANCELADO))->handle();

        $this->assertSame(0, PushInscricao::count());
    }

    public function test_texto_do_aviso(): void
    {
        $agendamento = Agendamento::withoutEvents(fn () => $this->agendamento(['inicio' => '2026-12-15 17:00:00', 'fim' => '2026-12-15 17:30:00']));

        $novo = NotificarEquipePushJob::conteudo($agendamento->fresh(), NotificarEquipePushJob::NOVO);
        $this->assertSame('Novo agendamento', $novo['title']);
        $this->assertStringStartsWith('Lucas, ', $novo['body']);
        $this->assertStringContainsString('15/12 às', $novo['body']);
        $this->assertSame('/painel/agenda', $novo['url']);

        $remarcado = NotificarEquipePushJob::conteudo($agendamento->fresh(), NotificarEquipePushJob::REMARCADO);
        $this->assertSame('Horário remarcado', $remarcado['title']);
        $this->assertStringStartsWith('Lucas mudou para ', $remarcado['body']);
    }
}
