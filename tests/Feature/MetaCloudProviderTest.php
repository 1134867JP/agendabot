<?php

namespace Tests\Feature;

use App\Jobs\MonitorarConexoesWhatsappJob;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EvolutionApiService;
use App\Services\WhatsApp\BotaoResposta;
use App\Services\WhatsApp\EvolutionProvider;
use App\Services\WhatsApp\MetaCloudProvider;
use App\Services\WhatsApp\ProvedorWhatsAppIndisponivelException;
use App\Services\WhatsApp\StatusConexao;
use App\Services\WhatsApp\WhatsAppManager;
use App\Services\WhatsAppSyncState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaCloudProviderTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(array $attrs = []): Tenant
    {
        $t = Tenant::create(array_merge(['nome' => 'Barbearia', 'slug' => 'barbearia-meta', 'tipo_servico' => 'barbeiro', 'ativo' => true], $attrs));
        $t->forceFill([
            'whatsapp_provider' => 'meta_cloud',
            'meta_waba_id' => '111',
            'meta_phone_number_id' => '222',
            'meta_access_token' => 'TOKEN-SECRETO',
        ])->save();

        return $t->refresh();
    }

    public function test_enviar_texto_usa_graph_com_bearer_e_devolve_id(): void
    {
        config(['services.meta.graph_version' => 'v21.0']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.ABC']]])]);

        $r = app(MetaCloudProvider::class)->enviarTexto($this->tenant(), '+55 (51) 99999-9999', 'Oi');

        $this->assertTrue($r->sucesso);
        $this->assertSame('wamid.ABC', $r->idExterno);
        Http::assertSent(function (Request $req) {
            return $req->url() === 'https://graph.facebook.com/v21.0/222/messages'
                && $req->hasHeader('Authorization', 'Bearer TOKEN-SECRETO')
                && $req['type'] === 'text' && $req['to'] === '5551999999999' && $req['text']['body'] === 'Oi';
        });
    }

    public function test_enviar_botoes_limita_a_tres_e_titulo_a_20_caracteres(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.B']]])]);

        $botoes = [
            new BotaoResposta('confirm:1', 'Confirmar presença agora mesmo'),
            new BotaoResposta('cancel:1', 'Cancelar'),
            new BotaoResposta('x:1', 'Três'),
            new BotaoResposta('y:1', 'Quatro'),
        ];
        $r = app(MetaCloudProvider::class)->enviarBotoes($this->tenant(), '5551999999999', 'Confirma?', $botoes);

        $this->assertTrue($r->sucesso);
        Http::assertSent(function (Request $req) {
            $b = $req['interactive']['action']['buttons'];

            return $req['type'] === 'interactive' && $req['interactive']['type'] === 'button'
                && count($b) === 3
                && $b[0]['reply']['id'] === 'confirm:1'
                && mb_strlen($b[0]['reply']['title']) === 20;
        });
    }

    public function test_enviar_template_com_parametros_e_botoes_quick_reply(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.T']]])]);

        $r = app(MetaCloudProvider::class)->enviarTemplate(
            $this->tenant(), '5551999999999', 'lembrete_confirmacao', ['Mariana', 'hoje às 15:00'],
            [new BotaoResposta('confirm:9', 'Confirmar'), new BotaoResposta('cancel:9', 'Cancelar')], 'texto alternativo',
        );

        $this->assertTrue($r->sucesso);
        Http::assertSent(function (Request $req) {
            $c = $req['template']['components'];

            return $req['type'] === 'template'
                && $req['template']['name'] === 'lembrete_confirmacao'
                && $req['template']['language']['code'] === 'pt_BR'
                && $c[0]['type'] === 'body' && $c[0]['parameters'][1]['text'] === 'hoje às 15:00'
                && $c[1]['sub_type'] === 'quick_reply' && $c[1]['index'] === '0' && $c[1]['parameters'][0]['payload'] === 'confirm:9'
                && $c[2]['index'] === '1' && $c[2]['parameters'][0]['payload'] === 'cancel:9';
        });
    }

    public function test_erro_da_graph_vira_falha_com_a_mensagem_da_meta(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Re-engagement message', 'code' => 131047]], 400)]);

        $r = app(MetaCloudProvider::class)->enviarTexto($this->tenant(), '5551999999999', 'Oi');

        $this->assertFalse($r->sucesso);
        $this->assertStringContainsString('Re-engagement message', $r->erro);
        $this->assertStringContainsString('131047', $r->erro);
    }

    public function test_sem_credenciais_falha_sem_chamar_a_graph(): void
    {
        Http::fake();
        $tenant = $this->tenant();
        $tenant->forceFill(['meta_access_token' => null])->save();

        $r = app(MetaCloudProvider::class)->enviarTexto($tenant->refresh(), '5551999999999', 'Oi');

        $this->assertFalse($r->sucesso);
        Http::assertNothingSent();
    }

    public function test_status_consulta_o_numero(): void
    {
        Http::fake(['graph.facebook.com/v21.0/222*' => Http::sequence()
            ->push(['display_phone_number' => '+55 51 99999-9999', 'status' => 'CONNECTED'])
            ->push(['error' => ['message' => 'Invalid OAuth', 'code' => 190]], 401)]);
        $provider = app(MetaCloudProvider::class);

        $tenant = $this->tenant();
        $this->assertSame(StatusConexao::CONECTADO, $provider->status($tenant)->estado);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/222') && str_contains($r->url(), 'fields='));

        $this->assertSame(StatusConexao::DESCONECTADO, $provider->status($tenant->refresh())->estado);
    }

    public function test_evolution_degrada_template_para_texto_alternativo(): void
    {
        $evolution = $this->mock(EvolutionApiService::class);
        $evolution->shouldReceive('enviarMensagem')->once()->with('inst', '5551999999999', 'corpo renderizado')->andReturn('id-1');
        $tenant = Tenant::create(['nome' => 'E', 'slug' => 'e-meta', 'tipo_servico' => 'barbeiro', 'evolution_instance' => 'inst']);

        $r = app(EvolutionProvider::class)->enviarTemplate($tenant, '5551999999999', 'qualquer', ['a'], [], 'corpo renderizado');

        $this->assertTrue($r->sucesso);
    }

    public function test_manager_resolve_meta_e_falha_sem_credenciais(): void
    {
        $this->assertInstanceOf(MetaCloudProvider::class, app(WhatsAppManager::class)->paraTenant($this->tenant()));

        $sem = Tenant::create(['nome' => 'S', 'slug' => 's-meta', 'tipo_servico' => 'barbeiro']);
        $sem->forceFill(['whatsapp_provider' => 'meta_cloud'])->save();
        $this->expectException(ProvedorWhatsAppIndisponivelException::class);
        $this->expectExceptionMessage('conexão não foi concluída');
        app(WhatsAppManager::class)->paraTenant($sem->refresh());
    }

    public function test_token_e_criptografado_e_nunca_vai_para_as_props_inertia(): void
    {
        $this->withoutVite();
        $tenant = $this->tenant();
        $this->assertNotSame('TOKEN-SECRETO', $tenant->getRawOriginal('meta_access_token'));
        $this->assertSame('TOKEN-SECRETO', $tenant->meta_access_token);
        $this->assertArrayNotHasKey('meta_access_token', $tenant->toArray());

        $user = User::factory()->create();
        $tenant->users()->attach($user->id, ['papel' => 'admin', 'ativo' => true]);
        $html = $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.whatsapp'))->assertOk()->getContent();

        $this->assertStringNotContainsString('TOKEN-SECRETO', $html);
        $this->assertStringNotContainsString($tenant->getRawOriginal('meta_access_token'), $html);
    }

    public function test_watchdog_atualiza_tenant_meta_sem_chamar_a_evolution(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth', 'code' => 190]], 401)]);
        $this->mock(EvolutionApiService::class)->shouldReceive('listarStatusInstancias')->once()->andReturn([]);
        $tenant = $this->tenant(['whatsapp_conectado' => true]);

        (new MonitorarConexoesWhatsappJob)->handle(app(EvolutionApiService::class), app(WhatsAppSyncState::class));

        $this->assertFalse($tenant->fresh()->whatsapp_conectado);
    }
}
