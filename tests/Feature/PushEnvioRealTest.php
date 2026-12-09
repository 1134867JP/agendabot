<?php

namespace Tests\Feature;

use App\Jobs\EnviarPushJob;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Push\PushService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Minishlink\WebPush\VAPID;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/**
 * Passa pela biblioteca de push de verdade (criptografia, assinatura VAPID e
 * requisição HTTP), só com o serviço do navegador simulado. Os outros testes
 * de push usam Bus::fake e não pegaram o envio quebrado na v11 da biblioteca.
 */
class PushEnvioRealTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $dono;

    /** @var array<int, array{request: RequestInterface}> */
    private array $enviados = [];

    private MockHandler $servico;

    protected function setUp(): void
    {
        parent::setUp();
        $chaves = VAPID::createVapidKeys();
        config([
            'services.webpush.public_key' => $chaves['publicKey'],
            'services.webpush.private_key' => $chaves['privateKey'],
            'services.webpush.subject' => 'https://agendou.app',
        ]);

        $this->servico = new MockHandler;
        $pilha = HandlerStack::create($this->servico);
        $pilha->push(Middleware::history($this->enviados));
        $this->app->instance('webpush.http', new Client(['handler' => $pilha]));

        $this->dono = User::factory()->create();
        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Push', 'slug' => 'barbearia-push-real', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
        $this->tenant->users()->attach($this->dono->id, ['papel' => 'admin']);
    }

    private function aparelho(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): PushSubscription
    {
        $chave = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $ec = openssl_pkey_get_details($chave)['ec'];
        $b64 = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

        return PushSubscription::create([
            'user_id' => $this->dono->id, 'tenant_id' => $this->tenant->id, 'endpoint' => $endpoint,
            'endpoint_hash' => PushSubscription::hashDoEndpoint($endpoint),
            'p256dh' => $b64("\x04".$ec['x'].$ec['y']), 'auth' => $b64(random_bytes(16)),
        ]);
    }

    public function test_botao_enviar_teste_entrega_no_servico_do_navegador(): void
    {
        $aparelho = $this->aparelho();
        $this->servico->append(new Response(201));

        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->postJson(route('tenant.push.teste'), ['endpoint' => $aparelho->endpoint])
            ->assertOk()->assertJson(['enviado' => true]);

        $this->assertCount(1, $this->enviados);
        $requisicao = $this->enviados[0]['request'];
        $this->assertSame('https://fcm.googleapis.com/fcm/send/abc', (string) $requisicao->getUri());
        $this->assertStringStartsWith('vapid t=', $requisicao->getHeaderLine('Authorization'));
        $this->assertSame('aes128gcm', $requisicao->getHeaderLine('Content-Encoding'));
        $this->assertNotSame('', (string) $requisicao->getBody());
        $this->assertNotNull($aparelho->fresh()->ultimo_envio_em);
    }

    public function test_aparelho_que_desativou_e_removido(): void
    {
        $aparelho = $this->aparelho();
        $this->servico->append(new Response(410));

        $this->assertSame('expirado', app(PushService::class)->enviarTeste($aparelho));
        $this->assertModelMissing($aparelho);
    }

    public function test_servico_fora_do_ar_responde_falhou(): void
    {
        $aparelho = $this->aparelho();
        $this->servico->append(new Response(503));

        $this->assertSame('falhou', app(PushService::class)->enviarTeste($aparelho));
        $this->assertModelExists($aparelho);
    }

    public function test_aviso_de_agendamento_sai_pelo_job(): void
    {
        $this->aparelho();
        $this->servico->append(new Response(201));

        (new EnviarPushJob($this->tenant->id, ['title' => 'Novo agendamento', 'body' => 'Ana', 'url' => '/painel/agenda', 'tag' => 'x']))
            ->handle(app(PushService::class));

        $this->assertCount(1, $this->enviados);
        $this->assertStringStartsWith('vapid t=', $this->enviados[0]['request']->getHeaderLine('Authorization'));
    }
}
