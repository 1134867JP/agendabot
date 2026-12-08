<?php

namespace Tests\Feature;

use App\Jobs\EnviarLembretesJob;
use App\Jobs\ProcessarMensagemWhatsapp;
use App\Jobs\SendOutboundMessageJob;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\OperationalEvent;
use App\Models\OutboundMessage;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EvolutionApiService;
use App\Services\OutboundMessageService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MetaCloudFluxoTest extends TestCase
{
    use RefreshDatabase;

    private const SEGREDO = 'segredo-do-app';

    private const FONE = '5551999999999';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-10-14 10:00:00', 'America/Sao_Paulo'));
        config([
            'services.meta.app_secret' => self::SEGREDO,
            'services.meta.webhook_verify_token' => 'verifica-123',
            'services.meta.app_id' => '999',
            'services.meta.config_id' => '555',
        ]);
        $this->tenant = $this->criarTenant('meta-a', '10010');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Webhook: handshake e assinatura ────────────────────────────────────

    public function test_handshake_devolve_o_challenge(): void
    {
        $this->get('/webhook/meta?hub.mode=subscribe&hub.verify_token=verifica-123&hub.challenge=4242')
            ->assertOk()->assertSee('4242', false);
    }

    public function test_handshake_com_token_errado_ou_modo_errado_e_403(): void
    {
        $this->get('/webhook/meta?hub.mode=subscribe&hub.verify_token=errado&hub.challenge=1')->assertForbidden();
        $this->get('/webhook/meta?hub.mode=outro&hub.verify_token=verifica-123&hub.challenge=1')->assertForbidden();
        config(['services.meta.webhook_verify_token' => '']);
        $this->get('/webhook/meta?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
    }

    public function test_assinatura_invalida_ou_ausente_e_403_e_nada_e_processado(): void
    {
        Queue::fake();
        $corpo = $this->corpoTexto('10010', 'Oi');

        $this->postarMeta($corpo, 'sha256='.hash_hmac('sha256', $corpo, 'outro-segredo'))->assertForbidden();
        $this->postarMeta($corpo, null)->assertForbidden();
        $this->postarMeta($corpo.' ', $this->assinar($corpo))->assertForbidden(); // corpo adulterado

        $this->assertSame(0, Mensagem::count());
        Queue::assertNothingPushed();
    }

    public function test_sem_app_secret_configurado_rejeita(): void
    {
        config(['services.meta.app_secret' => '']);
        $corpo = $this->corpoTexto('10010', 'Oi');

        $this->postarMeta($corpo, 'sha256='.hash_hmac('sha256', $corpo, ''))->assertForbidden();
    }

    public function test_texto_valido_segue_o_mesmo_pipeline_do_bot(): void
    {
        Queue::fake();
        $corpo = $this->corpoTexto('10010', 'Quero agendar um corte');

        $this->postarMeta($corpo, $this->assinar($corpo))->assertOk();

        $mensagem = Mensagem::where('conteudo', 'Quero agendar um corte')->first();
        $this->assertNotNull($mensagem);
        $this->assertSame('wamid.IN1', $mensagem->evolution_message_id);
        Queue::assertPushed(ProcessarMensagemWhatsapp::class);

        // Reentrega da Meta (mesmo wamid) não duplica.
        $this->postarMeta($corpo, $this->assinar($corpo))->assertOk();
        $this->assertSame(1, Mensagem::where('conteudo', 'Quero agendar um corte')->count());
    }

    public function test_resposta_do_dono_pelo_celular_pausa_o_bot_sem_acionar_a_ia(): void
    {
        Queue::fake();
        $corpo = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => 'w', 'changes' => [['field' => 'smb_message_echoes', 'value' => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => '5551900000000', 'phone_number_id' => '10010'],
            'message_echoes' => [['from' => '5551900000000', 'to' => self::FONE, 'id' => 'wamid.ECO1', 'type' => 'text', 'text' => ['body' => 'Oi Mariana, aqui é o João']]],
        ]]]]]]);

        $this->postarMeta($corpo, $this->assinar($corpo))->assertOk();

        $mensagem = Mensagem::where('conteudo', 'Oi Mariana, aqui é o João')->first();
        $this->assertNotNull($mensagem);
        $conversa = Conversa::where('tenant_id', $this->tenant->id)->where('telefone_cliente', self::FONE)->first();
        $this->assertSame('em_atendimento_humano', $conversa->status_v2);
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class);
    }

    public function test_tenant_e_achado_pelo_phone_number_id_e_isolado(): void
    {
        Queue::fake();
        $outro = $this->criarTenant('meta-b', '20020');
        $corpo = $this->corpoTexto('20020', 'Para o B');

        $this->postarMeta($corpo, $this->assinar($corpo))->assertOk();

        $this->assertSame(1, Conversa::where('tenant_id', $outro->id)->count());
        $this->assertSame(0, Conversa::where('tenant_id', $this->tenant->id)->count());
    }

    public function test_phone_number_id_desconhecido_ou_de_tenant_evolution_e_ignorado(): void
    {
        Queue::fake();
        $evo = Tenant::create(['nome' => 'Evo', 'slug' => 'evo-x', 'tipo_servico' => 'barbeiro', 'ativo' => true]);
        $evo->forceFill(['meta_phone_number_id' => '30030'])->save(); // provider continua evolution

        foreach (['30030', '99999'] as $id) {
            $corpo = $this->corpoTexto($id, 'Oi');
            $this->postarMeta($corpo, $this->assinar($corpo))->assertOk();
        }

        $this->assertSame(0, Mensagem::count());
    }

    public function test_statuses_sao_ignorados_e_midia_vira_texto_sintetico(): void
    {
        Queue::fake();
        $status = json_encode(['entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => '10010'], 'statuses' => [['id' => 'wamid.X', 'status' => 'delivered']],
        ]]]]]]);
        $this->postarMeta($status, $this->assinar($status))->assertOk();
        $this->assertSame(0, Mensagem::count());

        $audio = $this->corpo('10010', ['id' => 'wamid.AUD', 'from' => self::FONE, 'type' => 'audio', 'audio' => ['id' => 'm1']]);
        $this->postarMeta($audio, $this->assinar($audio))->assertOk();
        $this->assertSame('[áudio]', Mensagem::first()->conteudo);
    }

    // ── Botões confirm:/cancel: ────────────────────────────────────────────

    public function test_botao_confirm_confirma_o_agendamento_do_proprio_cliente(): void
    {
        Queue::fake();
        $ag = $this->agendamentoComPedido($this->tenant);

        $this->clicar('10010', "confirm:{$ag->id}", 'Confirmar');

        $ag->refresh();
        $this->assertSame('confirmado', $ag->status);
        $this->assertNotNull($ag->confirmed_by_client_at);
        $this->assertTrue(OutboundMessage::where('purpose', 'appointment_confirmation_reply')->where('conteudo', 'like', 'Presença confirmada%')->exists());
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class); // sem IA
    }

    public function test_botao_template_tipo_button_tambem_funciona_para_cancel(): void
    {
        Queue::fake();
        $ag = $this->agendamentoComPedido($this->tenant);

        $corpo = $this->corpo('10010', ['id' => 'wamid.BTN', 'from' => self::FONE, 'type' => 'button', 'button' => ['payload' => "cancel:{$ag->id}", 'text' => 'Cancelar']]);
        $this->postarMeta($corpo, $this->assinar($corpo))->assertOk();

        $ag->refresh();
        $this->assertSame('cancelado', $ag->status);
        $this->assertNotNull($ag->recusado_pelo_cliente_em);
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class);
    }

    public function test_botao_com_id_de_outro_tenant_nao_faz_nada(): void
    {
        Queue::fake();
        $outro = $this->criarTenant('meta-b', '20020');
        $alheio = $this->agendamentoComPedido($outro);

        $this->clicar('10010', "cancel:{$alheio->id}", 'Cancelar');

        $alheio->refresh();
        $this->assertSame('agendado', $alheio->status);
        $this->assertNull($alheio->recusado_pelo_cliente_em);
        $this->assertTrue(OutboundMessage::where('tenant_id', $this->tenant->id)->where('conteudo', 'like', 'Não encontrei esse horário%')->exists());
        $this->assertSame(0, OutboundMessage::where('tenant_id', $outro->id)->count());
    }

    public function test_botao_com_id_de_outro_cliente_do_mesmo_tenant_nao_faz_nada(): void
    {
        Queue::fake();
        $outroCliente = Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => 'Outro', 'telefone' => '5511888887777']);
        $alheio = $this->agendamentoComPedido($this->tenant, ['cliente_id' => $outroCliente->id, 'cliente_telefone' => '5511888887777']);

        $this->clicar('10010', "confirm:{$alheio->id}", 'Confirmar');

        $this->assertNull($alheio->fresh()->confirmed_by_client_at);
        $this->assertSame('agendado', $alheio->fresh()->status);
    }

    public function test_botao_de_agendamento_cancelado_ou_passado_ou_ja_respondido_nao_faz_nada(): void
    {
        Queue::fake();
        $cancelado = $this->agendamentoComPedido($this->tenant, ['status' => 'cancelado']);
        $passado = $this->agendamentoComPedido($this->tenant, [], '2026-10-13 15:00:00');
        $respondido = $this->agendamentoComPedido($this->tenant, ['confirmed_by_client_at' => now()->subHour(), 'status' => 'confirmado']);

        foreach ([$cancelado, $passado, $respondido] as $ag) {
            $this->clicar('10010', "cancel:{$ag->id}", 'Cancelar');
        }

        $this->assertSame('cancelado', $cancelado->fresh()->status);
        $this->assertNull($cancelado->fresh()->recusado_pelo_cliente_em);
        $this->assertSame('agendado', $passado->fresh()->status);
        $this->assertSame('confirmado', $respondido->fresh()->status);
        $this->assertSame(3, OutboundMessage::where('conteudo', 'like', 'Não encontrei esse horário%')->count());
    }

    public function test_payload_que_nao_e_nosso_segue_o_fluxo_normal(): void
    {
        Queue::fake();
        $this->clicar('10010', 'qualquer-coisa', 'Menu');

        Queue::assertPushed(ProcessarMensagemWhatsapp::class);
    }

    // ── Lembrete: template (Meta) x texto (Evolution) ──────────────────────

    public function test_lembrete_meta_sai_como_template_com_botoes_de_payload(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT']]])]);
        $ag = $this->criarAgendamento($this->tenant, ['lembrete_enviado' => false], '2026-10-14 11:30:00');

        $this->enfileirarLembrete($ag);
        $outbound = OutboundMessage::where('agendamento_id', $ag->id)->firstOrFail();
        (new SendOutboundMessageJob($outbound->id))->handle(app(EvolutionApiService::class));

        Http::assertSent(function (Request $req) use ($ag) {
            $c = $req['template']['components'] ?? [];

            return $req['type'] === 'template'
                && $req['template']['name'] === 'lembrete_confirmacao'
                && $c[0]['parameters'][0]['text'] === 'Mariana'
                && $c[1]['parameters'][0]['payload'] === "confirm:{$ag->id}"
                && $c[2]['parameters'][0]['payload'] === "cancel:{$ag->id}";
        });
        $outbound->refresh();
        $this->assertSame(OutboundMessage::STATUS_SENT, $outbound->status);
        $this->assertSame('wamid.OUT', $outbound->provider_message_id);
        $this->assertTrue((bool) $ag->fresh()->lembrete_enviado);
    }

    public function test_lembrete_evolution_continua_texto_sim_nao(): void
    {
        $this->mock(EvolutionApiService::class)
            ->shouldReceive('enviarMensagem')->once()
            ->withArgs(fn ($inst, $tel, $texto) => $inst === 'inst-evo' && str_contains($texto, 'Responda SIM para confirmar ou NÃO para cancelar.'))
            ->andReturn('evo-id');
        Http::fake();
        $evo = Tenant::create([
            'nome' => 'Evo', 'slug' => 'evo-l', 'tipo_servico' => 'barbeiro', 'ativo' => true, 'whatsapp_conectado' => true,
            'evolution_instance' => 'inst-evo', 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(5),
        ]);
        Cliente::create(['tenant_id' => $evo->id, 'nome' => 'Mariana', 'telefone' => self::FONE]);
        $ag = $this->criarAgendamento($evo, ['lembrete_enviado' => false], '2026-10-14 11:30:00');

        $this->enfileirarLembrete($ag);
        $outbound = OutboundMessage::where('agendamento_id', $ag->id)->firstOrFail();
        (new SendOutboundMessageJob($outbound->id))->handle(app(EvolutionApiService::class));

        Http::assertNothingSent();
        $this->assertSame(OutboundMessage::STATUS_SENT, $outbound->fresh()->status);
    }

    public function test_automatica_de_texto_livre_fora_da_janela_de_24h_falha_com_erro_claro(): void
    {
        Http::fake();
        $conversa = Conversa::create(['tenant_id' => $this->tenant->id, 'telefone_cliente' => self::FONE]);
        $outbound = $this->outbound('waitlist_offer', 'Vagou um horário!');

        (new SendOutboundMessageJob($outbound->id))->handle(app(EvolutionApiService::class));

        $outbound->refresh();
        $this->assertSame(OutboundMessage::STATUS_FAILED, $outbound->status);
        $this->assertStringContainsString('24 horas', $outbound->last_error);
        Http::assertNothingSent();
        $this->assertTrue(OperationalEvent::where('tenant_id', $this->tenant->id)->where('type', 'integration_failure')->exists());
        unset($conversa);
    }

    public function test_automatica_dentro_da_janela_de_24h_sai_como_texto(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.W']]])]);
        $conversa = Conversa::create(['tenant_id' => $this->tenant->id, 'telefone_cliente' => self::FONE]);
        $conversa->registrarMensagem('cliente', 'Oi');
        $outbound = $this->outbound('waitlist_offer', 'Vagou um horário!');

        (new SendOutboundMessageJob($outbound->id))->handle(app(EvolutionApiService::class));

        $this->assertSame(OutboundMessage::STATUS_SENT, $outbound->fresh()->status);
        Http::assertSent(fn (Request $r) => $r['type'] === 'text');
    }

    // ── Embedded Signup ────────────────────────────────────────────────────

    public function test_embedded_signup_troca_code_inscreve_o_app_e_salva_credenciais(): void
    {
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'TOK-NOVO']),
            'graph.facebook.com/*/77777/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/77777/phone_numbers*' => Http::response(['data' => [
                ['id' => '11111', 'display_phone_number' => '+55 51 98888-0000'],
                ['id' => '88888', 'display_phone_number' => '+55 51 99999-0000'],
            ]]),
        ]);
        $tenant = $this->criarTenant('meta-novo', null, 'evolution');
        $admin = $this->usuario($tenant, 'admin');

        $this->actingAs($admin)->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'CODE1', 'waba_id' => '77777', 'phone_number_id' => '88888'])
            ->assertOk()->assertJson(['ok' => true, 'display_phone' => '+55 51 99999-0000']);

        $tenant->refresh();
        $this->assertSame('meta_cloud', $tenant->whatsapp_provider);
        $this->assertSame('TOK-NOVO', $tenant->meta_access_token);
        $this->assertSame('77777', $tenant->meta_waba_id);
        $this->assertSame('88888', $tenant->meta_phone_number_id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth/access_token')
            && $r['client_id'] === '999' && $r['client_secret'] === self::SEGREDO && $r['code'] === 'CODE1');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/77777/subscribed_apps') && $r->hasHeader('Authorization', 'Bearer TOK-NOVO'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/77777/message_templates')
            && $r['name'] === 'lembrete_confirmacao' && $r['category'] === 'UTILITY'
            && $r->hasHeader('Authorization', 'Bearer TOK-NOVO'));
    }

    public function test_falha_ao_criar_o_modelo_nao_desfaz_a_conexao(): void
    {
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'TOK-NOVO']),
            'graph.facebook.com/*/77777/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/77777/phone_numbers*' => Http::response(['data' => [['id' => '88888']]]),
            'graph.facebook.com/*/77777/message_templates' => Http::response(['error' => ['message' => 'boom']], 500),
        ]);
        $tenant = $this->criarTenant('meta-novo', null, 'evolution');

        $this->actingAs($this->usuario($tenant, 'admin'))->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'C', 'waba_id' => '77777', 'phone_number_id' => '88888'])
            ->assertOk()->assertJson(['ok' => true]);

        $this->assertSame('meta_cloud', $tenant->fresh()->whatsapp_provider);
    }

    public function test_comando_cria_o_modelo_e_aceita_modelo_ja_existente(): void
    {
        Http::fake(['graph.facebook.com/*/w10010/message_templates' => Http::response(
            ['error' => ['message' => 'Invalid parameter', 'error_subcode' => 2388024]], 400,
        )]);

        $this->artisan('meta:template-lembrete')->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/w10010/message_templates')
            && $r->hasHeader('Authorization', 'Bearer tok-meta-a'));
    }

    public function test_comando_falha_quando_a_meta_recusa(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Permissão negada']], 403)]);

        $this->artisan('meta:template-lembrete')->assertFailed();
    }

    public function test_embedded_signup_recusa_numero_que_nao_e_da_conta_autorizada(): void
    {
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'TOK-NOVO']),
            'graph.facebook.com/*/77777/phone_numbers*' => Http::response(['data' => [['id' => '11111']]]),
            'graph.facebook.com/*' => Http::response(['success' => true]),
        ]);
        $tenant = $this->criarTenant('meta-novo', null, 'evolution');

        $this->actingAs($this->usuario($tenant, 'admin'))->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'C', 'waba_id' => '77777', 'phone_number_id' => '88888'])
            ->assertStatus(422)->assertJson(['ok' => false]);

        $this->assertSame('evolution', $tenant->fresh()->whatsapp_provider);
        $this->assertNull($tenant->fresh()->meta_phone_number_id);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'subscribed_apps'));
    }

    public function test_coexistencia_sem_phone_number_id_usa_o_unico_numero_da_conta(): void
    {
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'TOK-COEX']),
            'graph.facebook.com/*/77777/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/77777/phone_numbers*' => Http::response(['data' => [
                ['id' => '88888', 'display_phone_number' => '+55 51 99999-0000'],
            ]]),
        ]);
        $tenant = $this->criarTenant('meta-coex', null, 'evolution');

        $this->actingAs($this->usuario($tenant, 'admin'))->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'C', 'waba_id' => '77777'])
            ->assertOk()->assertJson(['ok' => true, 'display_phone' => '+55 51 99999-0000']);

        $tenant->refresh();
        $this->assertSame('meta_cloud', $tenant->whatsapp_provider);
        $this->assertSame('88888', $tenant->meta_phone_number_id);
    }

    public function test_coexistencia_sem_phone_number_id_e_varios_numeros_e_recusada(): void
    {
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'TOK-COEX']),
            'graph.facebook.com/*/77777/phone_numbers*' => Http::response(['data' => [['id' => '11111'], ['id' => '88888']]]),
            'graph.facebook.com/*' => Http::response(['success' => true]),
        ]);
        $tenant = $this->criarTenant('meta-coex', null, 'evolution');

        $this->actingAs($this->usuario($tenant, 'admin'))->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'C', 'waba_id' => '77777'])
            ->assertStatus(422)->assertJson(['ok' => false]);

        $this->assertSame('evolution', $tenant->fresh()->whatsapp_provider);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'subscribed_apps'));
    }

    public function test_coexistencia_com_numero_ja_de_outro_tenant_e_recusada(): void
    {
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'TOK-COEX']),
            'graph.facebook.com/*/77777/phone_numbers*' => Http::response(['data' => [['id' => '10010']]]),
            'graph.facebook.com/*' => Http::response(['success' => true]),
        ]);
        $tenant = $this->criarTenant('meta-coex', null, 'evolution');

        $this->actingAs($this->usuario($tenant, 'admin'))->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'C', 'waba_id' => '77777'])
            ->assertStatus(422)->assertJson(['ok' => false]);

        $this->assertSame('evolution', $tenant->fresh()->whatsapp_provider);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'subscribed_apps'));
    }

    public function test_embedded_signup_com_falha_na_troca_nao_muda_o_provedor(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'code expired']], 400)]);
        $tenant = $this->criarTenant('meta-novo', null, 'evolution');

        $this->actingAs($this->usuario($tenant, 'admin'))->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'X', 'waba_id' => '77777', 'phone_number_id' => '88888'])
            ->assertStatus(422)->assertJson(['ok' => false]);

        $this->assertSame('evolution', $tenant->fresh()->whatsapp_provider);
        $this->assertNull($tenant->fresh()->meta_access_token);
    }

    public function test_embedded_signup_so_para_admin(): void
    {
        Http::fake();
        $tenant = $this->criarTenant('meta-novo', null, 'evolution');

        $this->actingAs($this->usuario($tenant, 'recepcionista'))->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'X', 'waba_id' => '77777', 'phone_number_id' => '88888'])
            ->assertForbidden();
        $this->actingAs($this->usuario($tenant, 'recepcionista'))->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.desconectar'))->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame('evolution', $tenant->fresh()->whatsapp_provider);
    }

    public function test_embedded_signup_sem_config_da_erro_e_pagina_mostra_desabilitado(): void
    {
        Http::fake();
        config(['services.meta.config_id' => null]);
        $tenant = $this->criarTenant('meta-novo', null, 'evolution');
        $admin = $this->usuario($tenant, 'admin');

        $this->actingAs($admin)->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'X', 'waba_id' => '77777', 'phone_number_id' => '88888'])
            ->assertStatus(422);
        Http::assertNothingSent();

        $this->actingAs($admin)->withSession(['tenant_id' => $tenant->id])->get(route('tenant.whatsapp'))
            ->assertInertia(fn ($page) => $page->where('meta.disponivel', false)->where('meta.ativo', false));
    }

    public function test_numero_ja_conectado_a_outro_tenant_e_recusado(): void
    {
        Http::fake();
        $tenant = $this->criarTenant('meta-novo', null, 'evolution');

        $this->actingAs($this->usuario($tenant, 'admin'))->withSession(['tenant_id' => $tenant->id])
            ->postJson(route('tenant.whatsapp.meta.conectar'), ['code' => 'X', 'waba_id' => '77777', 'phone_number_id' => '10010'])
            ->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_voltar_para_evolution_apaga_credenciais(): void
    {
        $this->actingAs($this->usuario($this->tenant, 'admin'))->withSession(['tenant_id' => $this->tenant->id])
            ->postJson(route('tenant.whatsapp.meta.desconectar'))->assertOk();

        $t = $this->tenant->fresh();
        $this->assertSame('evolution', $t->whatsapp_provider);
        $this->assertNull($t->meta_access_token);
        $this->assertNull($t->meta_phone_number_id);
    }

    // ── helpers ────────────────────────────────────────────────────────────

    private function criarTenant(string $slug, ?string $phoneNumberId, string $provider = 'meta_cloud'): Tenant
    {
        $tenant = Tenant::create([
            'nome' => "Tenant {$slug}", 'slug' => $slug, 'tipo_servico' => 'barbeiro', 'ativo' => true, 'bot_ativo' => true,
            'whatsapp_conectado' => true, 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
        $tenant->forceFill(['whatsapp_provider' => $provider])->save();
        if ($phoneNumberId) {
            $tenant->forceFill(['meta_waba_id' => 'w'.$phoneNumberId, 'meta_phone_number_id' => $phoneNumberId, 'meta_access_token' => 'tok-'.$slug])->save();
        }
        Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Mariana', 'telefone' => self::FONE]);

        return $tenant->refresh();
    }

    private function usuario(Tenant $tenant, string $papel): User
    {
        $u = User::factory()->create();
        $tenant->users()->attach($u->id, ['papel' => $papel, 'ativo' => true]);

        return $u;
    }

    private function criarAgendamento(Tenant $tenant, array $o = [], string $horario = '2026-10-14 15:00:00'): Agendamento
    {
        $prof = Profissional::firstOrCreate(['tenant_id' => $tenant->id, 'nome' => 'Asafe'], ['ativo' => true]);
        $serv = Servico::firstOrCreate(['tenant_id' => $tenant->id, 'nome' => 'Corte'], ['duracao_minutos' => 30, 'ativo' => true]);
        $inicio = Carbon::parse($horario, 'America/Sao_Paulo');

        return Agendamento::create(array_merge([
            'tenant_id' => $tenant->id,
            'cliente_id' => Cliente::where('tenant_id', $tenant->id)->value('id'),
            'cliente_nome' => 'Mariana', 'cliente_telefone' => self::FONE,
            'profissional_id' => $prof->id, 'servico_id' => $serv->id,
            'inicio' => $inicio, 'fim' => $inicio->copy()->addMinutes(30),
            'data_hora' => $inicio->format('Y-m-d H:i:s'), 'duracao_minutos' => 30,
            'status' => 'agendado', 'origem' => 'bot',
        ], $o));
    }

    private function agendamentoComPedido(Tenant $tenant, array $o = [], string $horario = '2026-10-14 15:00:00'): Agendamento
    {
        return $this->criarAgendamento($tenant, array_merge(['lembrete_enviado' => true], $o), $horario);
    }

    private function enfileirarLembrete(Agendamento $ag): void
    {
        Agendamento::whereKey($ag->id)->update(['created_at' => now()->subDay()]);
        Queue::fake();
        (new EnviarLembretesJob)->handle(app(OutboundMessageService::class));
    }

    private function outbound(string $purpose, string $texto): OutboundMessage
    {
        return OutboundMessage::create([
            'tenant_id' => $this->tenant->id, 'telefone' => self::FONE, 'conteudo' => $texto,
            'purpose' => $purpose, 'idempotency_key' => uniqid('k', true), 'status' => OutboundMessage::STATUS_PENDING,
        ]);
    }

    private function corpo(string $phoneNumberId, array $mensagem): string
    {
        return json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => 'w', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => '5551900000000', 'phone_number_id' => $phoneNumberId],
            'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => $mensagem['from']]],
            'messages' => [$mensagem],
        ]]]]]]);
    }

    private function corpoTexto(string $phoneNumberId, string $texto): string
    {
        return $this->corpo($phoneNumberId, ['id' => 'wamid.IN1', 'from' => self::FONE, 'type' => 'text', 'text' => ['body' => $texto]]);
    }

    private function clicar(string $phoneNumberId, string $payload, string $titulo): void
    {
        $corpo = $this->corpo($phoneNumberId, [
            'id' => 'wamid.'.uniqid(), 'from' => self::FONE, 'type' => 'interactive',
            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => $payload, 'title' => $titulo]],
        ]);
        $this->postarMeta($corpo, $this->assinar($corpo))->assertOk();
    }

    private function assinar(string $corpo): string
    {
        return 'sha256='.hash_hmac('sha256', $corpo, self::SEGREDO);
    }

    private function postarMeta(string $corpo, ?string $assinatura)
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($assinatura !== null) {
            $server['HTTP_X_HUB_SIGNATURE_256'] = $assinatura;
        }

        return $this->call('POST', '/webhook/meta', [], [], [], $server, $corpo);
    }
}
