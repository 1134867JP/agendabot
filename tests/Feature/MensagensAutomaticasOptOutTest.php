<?php

namespace Tests\Feature;

use App\Jobs\EnviarLembretesJob;
use App\Jobs\ProcessarMensagemWhatsapp;
use App\Jobs\RecoverOutboundMessagesJob;
use App\Jobs\SendAppointmentConfirmationsJob;
use App\Jobs\SendOutboundMessageJob;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\OutboundMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EvolutionApiService;
use App\Services\OutboundMessageService;
use App\Services\PreferenciaMensagensService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MensagensAutomaticasOptOutTest extends TestCase
{
    use RefreshDatabase;

    private const TELEFONE = '5551999999999';

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create();
        $this->tenant = $this->criarTenant('barbearia-opt-out');
        $this->tenant->users()->attach($this->admin->id, ['papel' => 'admin', 'ativo' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── SAIR / VOLTAR pelo WhatsApp ────────────────────────────────────────

    /**
     * @return array<string, array{string}>
     */
    public static function variacoesSair(): array
    {
        return [
            'minúsculo' => ['sair'],
            'maiúsculo' => ['SAIR'],
            'com ponto' => ['Sair.'],
            'com espaços e exclamação' => ['  sair!! '],
            'parar' => ['parar'],
            'stop' => ['STOP'],
            'cancelar lembretes' => ['Cancelar lembretes'],
        ];
    }

    #[DataProvider('variacoesSair')]
    public function test_cliente_responde_sair_e_para_de_receber_sem_passar_pelo_bot(string $texto): void
    {
        Queue::fake();
        $cliente = $this->criarCliente($this->tenant);

        $this->enviarWebhook($this->tenant, $texto)->assertOk();

        $cliente->refresh();
        $this->assertNotNull($cliente->mensagens_automaticas_desativadas_em);
        $this->assertFalse($cliente->aceitaMensagensAutomaticas());
        $this->assertSame(Cliente::ALTERADO_PELO_CLIENTE, $cliente->mensagens_automaticas_alteradas_por);
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class);
        Queue::assertPushed(SendOutboundMessageJob::class, 1);
        $this->assertDatabaseHas('outbound_messages', [
            'tenant_id' => $this->tenant->id,
            'telefone' => self::TELEFONE,
            'conteudo' => PreferenciaMensagensService::RESPOSTA_SAIR,
            'purpose' => 'automatic_messages_preference',
        ]);
    }

    public function test_sair_de_numero_sem_cadastro_cria_o_cliente_ja_marcado(): void
    {
        Queue::fake();

        $this->enviarWebhook($this->tenant, 'Sair.')->assertOk();

        $cliente = Cliente::where('tenant_id', $this->tenant->id)->where('telefone', self::TELEFONE)->firstOrFail();
        $this->assertNotNull($cliente->mensagens_automaticas_desativadas_em);
        $this->assertSame($cliente->id, Conversa::where('tenant_id', $this->tenant->id)->value('cliente_id'));
    }

    public function test_sair_funciona_com_bot_desligado(): void
    {
        Queue::fake();
        $this->tenant->update(['bot_ativo' => false]);
        $cliente = $this->criarCliente($this->tenant);

        $this->enviarWebhook($this->tenant, 'SAIR')->assertOk();

        $this->assertNotNull($cliente->fresh()->mensagens_automaticas_desativadas_em);
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function frasesComuns(): array
    {
        return [
            'sair no meio da frase' => ['posso sair mais cedo?'],
            'cancelar sozinho é cancelar o horário' => ['cancelar'],
            'parar no meio da frase' => ['onde posso parar o carro?'],
        ];
    }

    #[DataProvider('frasesComuns')]
    public function test_frase_que_contem_a_palavra_segue_para_o_bot(string $texto): void
    {
        Queue::fake();
        $cliente = $this->criarCliente($this->tenant);

        $this->enviarWebhook($this->tenant, $texto)->assertOk();

        $this->assertNull($cliente->fresh()->mensagens_automaticas_desativadas_em);
        Queue::assertPushed(ProcessarMensagemWhatsapp::class);
        $this->assertSame(0, OutboundMessage::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function variacoesVoltar(): array
    {
        return [
            'minúsculo' => ['voltar'],
            'maiúsculo' => ['VOLTAR'],
            'frase curta' => ['Voltar a receber'],
        ];
    }

    #[DataProvider('variacoesVoltar')]
    public function test_cliente_responde_voltar_e_volta_a_receber(string $texto): void
    {
        Queue::fake();
        $cliente = $this->criarCliente($this->tenant, ['mensagens_automaticas_desativadas_em' => now()->subDay()]);

        $this->enviarWebhook($this->tenant, $texto)->assertOk();

        $cliente->refresh();
        $this->assertNull($cliente->mensagens_automaticas_desativadas_em);
        $this->assertNotNull($cliente->mensagens_automaticas_alteradas_em);
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class);
        $this->assertDatabaseHas('outbound_messages', [
            'conteudo' => PreferenciaMensagensService::RESPOSTA_VOLTAR,
            'purpose' => 'automatic_messages_preference',
        ]);
    }

    public function test_voltar_de_quem_nunca_saiu_e_conversa_normal_com_o_bot(): void
    {
        Queue::fake();
        $cliente = $this->criarCliente($this->tenant);

        $this->enviarWebhook($this->tenant, 'voltar')->assertOk();

        $this->assertNull($cliente->fresh()->mensagens_automaticas_alteradas_em);
        Queue::assertPushed(ProcessarMensagemWhatsapp::class);
        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_sair_repetido_mantem_a_data_original(): void
    {
        Queue::fake();
        $desde = now()->subDays(3)->startOfSecond();
        $cliente = $this->criarCliente($this->tenant, ['mensagens_automaticas_desativadas_em' => $desde]);

        $this->enviarWebhook($this->tenant, 'sair')->assertOk();

        $this->assertTrue($cliente->fresh()->mensagens_automaticas_desativadas_em->equalTo($desde));
    }

    // ── Envios automáticos respeitam o opt-out ─────────────────────────────

    public function test_lembrete_nao_e_enviado_para_quem_saiu_e_volta_depois_do_voltar(): void
    {
        $cliente = $this->criarCliente($this->tenant, ['mensagens_automaticas_desativadas_em' => now()]);
        $agendamento = $this->criarAgendamentoNaJanelaDoLembrete($this->tenant, ['cliente_id' => $cliente->id]);

        $this->mock(EvolutionApiService::class, fn ($mock) => $mock->shouldNotReceive('enviarMensagem'));
        EnviarLembretesJob::dispatchSync();

        $this->assertFalse($agendamento->fresh()->lembrete_enviado);
        $this->assertSame(0, OutboundMessage::where('purpose', 'appointment_reminder')->count());

        app(PreferenciaMensagensService::class)->reativar($cliente, Cliente::ALTERADO_PELO_CLIENTE);
        $this->mock(EvolutionApiService::class, fn ($mock) => $mock->shouldReceive('enviarMensagem')->once()->andReturn(true));
        EnviarLembretesJob::dispatchSync();

        $this->assertTrue($agendamento->fresh()->lembrete_enviado);
    }

    public function test_lembrete_respeita_o_telefone_gravado_em_outro_formato(): void
    {
        $this->criarCliente($this->tenant, ['mensagens_automaticas_desativadas_em' => now()]);
        // Agendamento manual sem vínculo de cliente e telefone sem o 55.
        $this->criarAgendamentoNaJanelaDoLembrete($this->tenant, ['cliente_telefone' => '51999999999']);

        $this->mock(EvolutionApiService::class, fn ($mock) => $mock->shouldNotReceive('enviarMensagem'));
        EnviarLembretesJob::dispatchSync();

        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_confirmacao_automatica_nao_e_enfileirada_para_quem_saiu(): void
    {
        Queue::fake();
        $tenant = $this->criarTenant('clinica-opt-out', 'clinica');
        $saiu = $this->criarCliente($tenant, ['mensagens_automaticas_desativadas_em' => now()]);
        $outro = $this->criarCliente($tenant, ['telefone' => '5551988887777', 'nome' => 'Outro']);

        foreach ([$saiu, $outro] as $cliente) {
            $inicio = now()->addHours(40);
            Agendamento::create([
                'tenant_id' => $tenant->id,
                'cliente_id' => $cliente->id,
                'cliente_nome' => $cliente->nome,
                'cliente_telefone' => $cliente->telefone,
                'inicio' => $inicio,
                'fim' => $inicio->copy()->addMinutes(30),
                'data_hora' => $inicio,
                'duracao_minutos' => 30,
                'status' => 'agendado',
                'origem' => 'manual',
            ]);
        }

        (new SendAppointmentConfirmationsJob)->handle(app(OutboundMessageService::class));

        $this->assertSame(
            [$outro->telefone],
            OutboundMessage::where('purpose', 'appointment_confirmation')->pluck('telefone')->all(),
        );
    }

    public function test_lembrete_ja_na_fila_nao_sai_se_o_cliente_saiu_antes_do_envio_nem_volta_na_recuperacao(): void
    {
        Queue::fake();
        $cliente = $this->criarCliente($this->tenant);
        $agendamento = $this->criarAgendamentoNaJanelaDoLembrete($this->tenant, ['cliente_id' => $cliente->id]);
        $outbound = app(OutboundMessageService::class)->queue(
            tenant: $this->tenant,
            telefone: self::TELEFONE,
            conteudo: 'Lembrete',
            purpose: 'appointment_reminder',
            idempotencyKey: "appointment-reminder:{$agendamento->id}",
            agendamento: $agendamento,
        );
        $this->assertNotNull($outbound);

        app(PreferenciaMensagensService::class)->desativar($cliente, Cliente::ALTERADO_PELO_CLIENTE);

        $evolution = $this->mock(EvolutionApiService::class);
        $evolution->shouldNotReceive('enviarMensagem');
        (new SendOutboundMessageJob($outbound->id))->handle($evolution);

        $this->assertSame(OutboundMessage::STATUS_SKIPPED, $outbound->fresh()->status);
        $this->assertFalse($agendamento->fresh()->lembrete_enviado);

        Carbon::setTestNow(now()->addHour());
        Queue::fake();
        (new RecoverOutboundMessagesJob)->handle();
        Queue::assertNotPushed(SendOutboundMessageJob::class);
        $this->assertSame(OutboundMessage::STATUS_SKIPPED, $outbound->fresh()->status);
    }

    public function test_mensagem_manual_do_dono_e_resposta_ao_cliente_continuam_saindo(): void
    {
        $cliente = $this->criarCliente($this->tenant, ['mensagens_automaticas_desativadas_em' => now()]);
        $conversa = Conversa::create([
            'tenant_id' => $this->tenant->id,
            'cliente_id' => $cliente->id,
            'telefone_cliente' => self::TELEFONE,
            'status_v2' => 'ativa',
        ]);

        $this->mock(EvolutionApiService::class, fn ($mock) => $mock->shouldReceive('enviarMensagem')
            ->once()
            ->with('instancia-barbearia-opt-out', self::TELEFONE, 'Oi, seu horário foi remarcado.')
            ->andReturn(true));

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->post(route('tenant.conversas.enviar', $conversa), ['conteudo' => 'Oi, seu horário foi remarcado.'])
            ->assertRedirect();

        $this->assertDatabaseHas('outbound_messages', [
            'conversa_id' => $conversa->id,
            'status' => OutboundMessage::STATUS_SENT,
        ]);

        $this->assertTrue(app(OutboundMessageService::class)->podeEnviarAutomatica($this->tenant->id, '5551988887777'));
        $this->assertFalse(app(OutboundMessageService::class)->podeEnviarAutomatica($this->tenant->id, self::TELEFONE));
    }

    // ── Isolamento entre tenants ───────────────────────────────────────────

    public function test_sair_no_tenant_a_nao_afeta_o_tenant_b(): void
    {
        Queue::fake();
        $tenantB = $this->criarTenant('arena-opt-out');
        $clienteA = $this->criarCliente($this->tenant);
        $clienteB = $this->criarCliente($tenantB);

        $this->enviarWebhook($this->tenant, 'SAIR')->assertOk();

        $this->assertNotNull($clienteA->fresh()->mensagens_automaticas_desativadas_em);
        $this->assertNull($clienteB->fresh()->mensagens_automaticas_desativadas_em);
        $this->assertFalse(app(OutboundMessageService::class)->podeEnviarAutomatica($this->tenant->id, self::TELEFONE));
        $this->assertTrue(app(OutboundMessageService::class)->podeEnviarAutomatica($tenantB->id, self::TELEFONE));

        $this->criarAgendamentoNaJanelaDoLembrete($tenantB, ['cliente_id' => $clienteB->id]);
        $this->criarAgendamentoNaJanelaDoLembrete($this->tenant, ['cliente_id' => $clienteA->id]);
        (new EnviarLembretesJob)->handle(app(OutboundMessageService::class));

        $this->assertSame(
            [$tenantB->id],
            OutboundMessage::where('purpose', 'appointment_reminder')->pluck('tenant_id')->all(),
        );
    }

    // ── Painel ─────────────────────────────────────────────────────────────

    public function test_dono_desativa_e_reativa_pelo_painel_com_registro(): void
    {
        $cliente = $this->criarCliente($this->tenant);

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->patch(route('tenant.clientes.mensagens-automaticas', $cliente), ['ativas' => false])
            ->assertRedirect()
            ->assertSessionHas('success');

        $cliente->refresh();
        $this->assertNotNull($cliente->mensagens_automaticas_desativadas_em);
        $this->assertSame(Cliente::ALTERADO_PELA_EQUIPE, $cliente->mensagens_automaticas_alteradas_por);
        $this->assertDatabaseHas('operational_events', [
            'tenant_id' => $this->tenant->id,
            'type' => 'automatic_messages_disabled',
        ]);

        Carbon::setTestNow(now()->addDay());
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->patch(route('tenant.clientes.mensagens-automaticas', $cliente), ['ativas' => true])
            ->assertRedirect();

        $cliente->refresh();
        $this->assertNull($cliente->mensagens_automaticas_desativadas_em);
        $this->assertTrue($cliente->mensagens_automaticas_alteradas_em->isSameDay(now()));
    }

    public function test_pagina_do_cliente_e_lista_mostram_o_opt_out(): void
    {
        $cliente = $this->criarCliente($this->tenant, ['mensagens_automaticas_desativadas_em' => now()]);

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.clientes.show', $cliente))
            ->assertOk()->assertInertia(fn ($page) => $page
            ->component('Tenant/Clientes/Show')
            ->whereNot('cliente.mensagens_automaticas_desativadas_em', null));

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.clientes.index'))
            ->assertInertia(fn ($page) => $page
                ->component('Tenant/Clientes/Index')
                ->whereNot('clientes.data.0.mensagens_automaticas_desativadas_em', null));
    }

    public function test_recepcionista_nao_altera_e_outro_tenant_nao_acessa(): void
    {
        $cliente = $this->criarCliente($this->tenant);
        $recepcionista = User::factory()->create();
        $this->tenant->users()->attach($recepcionista->id, ['papel' => 'recepcionista', 'ativo' => true]);

        $this->actingAs($recepcionista)->withSession(['tenant_id' => $this->tenant->id])
            ->patch(route('tenant.clientes.mensagens-automaticas', $cliente), ['ativas' => false])
            ->assertForbidden();

        $tenantB = $this->criarTenant('outra-barbearia');
        $adminB = User::factory()->create();
        $tenantB->users()->attach($adminB->id, ['papel' => 'admin', 'ativo' => true]);

        $this->actingAs($adminB)->withSession(['tenant_id' => $tenantB->id])
            ->patch(route('tenant.clientes.mensagens-automaticas', $cliente), ['ativas' => false])
            ->assertForbidden();

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->patch(route('tenant.clientes.mensagens-automaticas', $cliente), [])
            ->assertSessionHasErrors('ativas');

        $this->assertNull($cliente->fresh()->mensagens_automaticas_desativadas_em);
    }

    // ── Apoio ──────────────────────────────────────────────────────────────

    private function criarTenant(string $slug, string $tipo = 'barbeiro'): Tenant
    {
        return Tenant::create([
            'nome' => "Tenant {$slug}",
            'slug' => $slug,
            'tipo_servico' => $tipo,
            'ativo' => true,
            'bot_ativo' => true,
            'whatsapp_conectado' => true,
            'evolution_instance' => "instancia-{$slug}",
            'webhook_token' => "token-{$slug}",
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
    }

    private function criarCliente(Tenant $tenant, array $overrides = []): Cliente
    {
        return Cliente::create(array_merge([
            'tenant_id' => $tenant->id,
            'nome' => 'Mariana',
            'telefone' => self::TELEFONE,
        ], $overrides));
    }

    /**
     * Relógio às 10:00 e atendimento às 11:30 de hoje: dentro da janela de 2h
     * do lembrete da barbearia.
     */
    private function criarAgendamentoNaJanelaDoLembrete(Tenant $tenant, array $overrides = []): Agendamento
    {
        Carbon::setTestNow(Carbon::parse('2026-10-14 10:00:00', 'America/Sao_Paulo'));
        $inicio = Carbon::parse('2026-10-14 11:30:00', 'America/Sao_Paulo');

        $agendamento = Agendamento::create(array_merge([
            'tenant_id' => $tenant->id,
            'cliente_nome' => 'Mariana',
            'cliente_telefone' => self::TELEFONE,
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addMinutes(30),
            'data_hora' => $inicio,
            'duracao_minutos' => 30,
            'status' => 'agendado',
            'origem' => 'manual',
            'lembrete_enviado' => false,
        ], $overrides));
        $agendamento->created_at = Carbon::parse('2026-10-13 18:00:00', 'America/Sao_Paulo');
        $agendamento->save();

        return $agendamento;
    }

    private function enviarWebhook(Tenant $tenant, string $texto): TestResponse
    {
        return $this->withHeader('X-Webhook-Token', $tenant->webhook_token)
            ->postJson("/webhook/{$tenant->slug}", [
                'event' => 'messages.upsert',
                'data' => [
                    'key' => [
                        'remoteJid' => self::TELEFONE.'@s.whatsapp.net',
                        'fromMe' => false,
                        'id' => 'MSG_'.uniqid('', true),
                    ],
                    'messageType' => 'conversation',
                    'message' => ['conversation' => $texto],
                ],
            ]);
    }
}
