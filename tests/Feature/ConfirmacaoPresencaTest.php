<?php

namespace Tests\Feature;

use App\Exceptions\HorarioIndisponivelException;
use App\Jobs\AlertarSemConfirmacaoJob;
use App\Jobs\EnviarLembretesJob;
use App\Jobs\ProcessarMensagemWhatsapp;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\OperationalEvent;
use App\Models\OutboundMessage;
use App\Models\Profissional;
use App\Models\Recurso;
use App\Models\Servico;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AgendamentoService;
use App\Services\EvolutionApiService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Lembrete pedindo confirmação: o cliente responde SIM/NÃO pelo WhatsApp e,
 * sem resposta até X horas antes, o dono é avisado no painel.
 */
class ConfirmacaoPresencaTest extends TestCase
{
    use RefreshDatabase;

    private const TELEFONE = '5551999999999';

    private const TZ = 'America/Sao_Paulo';

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // 10:00 de quarta-feira em São Paulo.
        Carbon::setTestNow(Carbon::parse('2026-10-14 10:00:00', self::TZ));

        $this->admin = User::factory()->create();
        $this->tenant = $this->criarTenant('barbearia-confirmacao');
        $this->tenant->users()->attach($this->admin->id, ['papel' => 'admin', 'ativo' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Lembrete ───────────────────────────────────────────────────────────

    public function test_lembrete_termina_pedindo_confirmacao_e_marca_o_pedido(): void
    {
        $agendamento = $this->criarAgendamento(['lembrete_enviado' => false], horario: '2026-10-14 11:30:00');
        $agendamento->created_at = Carbon::parse('2026-10-13 18:00:00', self::TZ);
        $agendamento->save();
        $this->tenant->update(['configuracoes' => ['lembrete_texto' => 'Chegue 5 minutos antes.']]);

        $textos = [];
        $this->mock(EvolutionApiService::class, function ($mock) use (&$textos) {
            $mock->shouldReceive('enviarMensagem')->andReturnUsing(function ($i, $t, $texto) use (&$textos) {
                $textos[] = $texto;

                return true;
            });
        });

        EnviarLembretesJob::dispatchSync();

        $this->assertCount(1, $textos);
        $this->assertStringContainsString('Chegue 5 minutos antes.', $textos[0]);
        $this->assertStringEndsWith('Responda SIM para confirmar ou NÃO para cancelar.', $textos[0]);
        $agendamento->refresh();
        $this->assertTrue($agendamento->lembrete_enviado);
        $this->assertTrue(Agendamento::whereKey($agendamento->id)->aguardandoConfirmacao()->exists());
    }

    public function test_quem_ja_confirmou_recebe_lembrete_sem_novo_pedido(): void
    {
        $agendamento = $this->criarAgendamento(['lembrete_enviado' => false, 'confirmed_by_client_at' => now()->subDay()]);
        $agendamento->load('tenant');

        $texto = EnviarLembretesJob::montarMensagem($agendamento, null);

        $this->assertStringNotContainsString('Responda SIM', $texto);
        $this->assertStringEndsWith('_Até já!_', $texto);
    }

    public function test_lembrete_real_seguido_de_sim_confirma(): void
    {
        $agendamento = $this->criarAgendamento(['lembrete_enviado' => false], horario: '2026-10-14 11:30:00');
        $agendamento->created_at = Carbon::parse('2026-10-13 18:00:00', self::TZ);
        $agendamento->save();
        $this->mock(EvolutionApiService::class, fn ($mock) => $mock->shouldReceive('enviarMensagem')->andReturn(true));

        EnviarLembretesJob::dispatchSync();
        Carbon::setTestNow(now()->addMinutes(10));
        Queue::fake();

        $this->enviarWebhook($this->tenant, 'Sim')->assertOk();

        $this->assertNotNull($agendamento->fresh()->confirmed_by_client_at);
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class);
    }

    // ── SIM ────────────────────────────────────────────────────────────────

    public static function respostasSim(): array
    {
        return [
            'SIM' => ['SIM'], 'sim' => ['sim'], 'confirmo' => ['confirmo'], 'ok' => ['ok'],
            'joinha' => ['👍'], 'joinha com tom de pele' => ['👍🏽'], 'pode ser' => ['pode ser'],
            'sim, confirmo!' => ['Sim, confirmo!'], 'ok obrigado' => ['ok, obrigado'], 'siiim' => ['siiim'],
        ];
    }

    #[DataProvider('respostasSim')]
    public function test_sim_confirma_e_responde_com_o_resumo(string $texto): void
    {
        Queue::fake();
        $agendamento = $this->agendamentoComPedido();

        $this->enviarWebhook($this->tenant, $texto)->assertOk();

        $agendamento->refresh();
        $this->assertNotNull($agendamento->confirmed_by_client_at);
        $this->assertSame('confirmado', $agendamento->status);
        $this->assertNull($agendamento->recusado_pelo_cliente_em);
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class);

        $resposta = $this->ultimaResposta();
        $this->assertStringContainsString('Presença confirmada!', $resposta);
        $this->assertStringContainsString('hoje às 15:00', $resposta);
        $this->assertStringContainsString('Corte com Asafe', $resposta);
        $this->assertDatabaseHas('outbound_messages', [
            'tenant_id' => $this->tenant->id,
            'purpose' => 'appointment_confirmation_reply',
            'conteudo' => $resposta,
        ]);
    }

    // ── NÃO ────────────────────────────────────────────────────────────────

    public static function respostasNao(): array
    {
        return [
            'NÃO' => ['NÃO'], 'nao' => ['nao'], 'não vou' => ['não vou'], 'cancela' => ['cancela'],
            'não posso' => ['Não posso.'], 'não vou poder, desculpa' => ['não vou poder, desculpa'],
            'X vermelho' => ['❌'], 'não, obrigado' => ['Não, obrigado'],
        ];
    }

    #[DataProvider('respostasNao')]
    public function test_nao_cancela_registra_e_oferece_remarcar(string $texto): void
    {
        Queue::fake();
        $agendamento = $this->agendamentoComPedido();

        $this->enviarWebhook($this->tenant, $texto)->assertOk();

        $agendamento->refresh();
        $this->assertSame('cancelado', $agendamento->status);
        $this->assertNotNull($agendamento->recusado_pelo_cliente_em);
        $this->assertNull($agendamento->confirmed_by_client_at);
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class);

        $resposta = $this->ultimaResposta();
        $this->assertStringContainsString('hoje às 15:00 foi cancelado', $resposta);
        $this->assertStringContainsString('Quer remarcar?', $resposta);
        $this->assertDatabaseHas('operational_events', [
            'tenant_id' => $this->tenant->id,
            'type' => 'appointment_declined_by_client',
        ]);
    }

    public function test_nao_libera_o_horario_e_double_booking_continua_protegido(): void
    {
        Queue::fake();
        $recurso = Recurso::create(['tenant_id' => $this->tenant->id, 'nome' => 'Cadeira 1', 'ativo' => true]);
        $inicio = Carbon::parse('2026-10-14 15:00:00', self::TZ);
        $agendamento = $this->agendamentoComPedido(['recurso_id' => $recurso->id, 'profissional_id' => null]);
        $servico = app(AgendamentoService::class);
        $novo = fn (string $nome) => $servico->criar($this->tenant, [
            'recurso_id' => $recurso->id, 'cliente_nome' => $nome, 'cliente_telefone' => '5551988887777',
            'inicio' => $inicio->format('Y-m-d H:i:s'), 'fim' => $inicio->copy()->addMinutes(30)->format('Y-m-d H:i:s'),
            'status' => 'agendado', 'origem' => 'manual',
        ]);

        try {
            $novo('Antes do NÃO');
            $this->fail('O horário ainda estava ocupado.');
        } catch (HorarioIndisponivelException) {
            // esperado
        }

        $this->enviarWebhook($this->tenant, 'não')->assertOk();
        $this->assertSame('cancelado', $agendamento->fresh()->status);

        $this->assertSame('agendado', $novo('Pegou a vaga')->status);
        $this->expectException(HorarioIndisponivelException::class);
        $novo('Terceiro');
    }

    public function test_nao_sem_permissao_de_cancelar_pelo_whatsapp_chama_a_equipe(): void
    {
        Queue::fake();
        $this->tenant->update(['configuracoes' => ['regras_agendamento' => ['permite_cliente_cancelar' => false]]]);
        $agendamento = $this->agendamentoComPedido();

        $this->enviarWebhook($this->tenant, 'não vou')->assertOk();

        $agendamento->refresh();
        $this->assertSame('agendado', $agendamento->status);
        $this->assertNotNull($agendamento->recusado_pelo_cliente_em);
        $this->assertSame('aguardando_humano', Conversa::where('tenant_id', $this->tenant->id)->value('status_v2'));
        $this->assertStringContainsString('Avisei a equipe', $this->ultimaResposta());
    }

    // ── Vai para o bot ─────────────────────────────────────────────────────

    public static function mensagensAmbiguas(): array
    {
        return [
            ['sim, mas posso ir às 16h?'], ['não sei ainda'], ['pode ser mais tarde?'],
            ['talvez'], ['quero remarcar'], ['ok, pode cancelar'], ['qual o endereço?'],
        ];
    }

    #[DataProvider('mensagensAmbiguas')]
    public function test_mensagem_ambigua_segue_para_o_bot(string $texto): void
    {
        Queue::fake();
        $agendamento = $this->agendamentoComPedido();

        $this->enviarWebhook($this->tenant, $texto)->assertOk();

        Queue::assertPushed(ProcessarMensagemWhatsapp::class, 1);
        $agendamento->refresh();
        $this->assertSame('agendado', $agendamento->status);
        $this->assertNull($agendamento->confirmed_by_client_at);
        $this->assertNull($agendamento->recusado_pelo_cliente_em);
    }

    public function test_sem_agendamento_aguardando_confirmacao_segue_para_o_bot(): void
    {
        Queue::fake();
        // Horário futuro, mas sem pedido de confirmação enviado.
        $semPedido = $this->criarAgendamento(['lembrete_enviado' => false]);
        // Pedido enviado, mas já passou.
        $passado = $this->criarAgendamento(['lembrete_enviado' => true], horario: '2026-10-14 09:00:00');
        // Já respondido.
        $respondido = $this->criarAgendamento(['lembrete_enviado' => true, 'confirmed_by_client_at' => now()], horario: '2026-10-14 17:00:00');

        $this->enviarWebhook($this->tenant, 'sim')->assertOk();

        Queue::assertPushed(ProcessarMensagemWhatsapp::class, 1);
        $this->assertNull($semPedido->fresh()->confirmed_by_client_at);
        $this->assertNull($passado->fresh()->confirmed_by_client_at);
        $this->assertSame('agendado', $respondido->fresh()->status);
    }

    public function test_sim_respondendo_ao_bot_depois_do_lembrete_segue_para_o_bot(): void
    {
        Queue::fake();
        $agendamento = $this->agendamentoComPedido();
        $conversa = $this->conversa();
        Carbon::setTestNow(now()->addMinutes(5));
        $conversa->registrarMensagem('cliente', 'tem horário amanhã também?');
        $conversa->registrarMensagem('bot', 'Tem sim, às 10h. Quer que eu marque?');
        Carbon::setTestNow(now()->addMinute());

        $this->enviarWebhook($this->tenant, 'não')->assertOk();

        Queue::assertPushed(ProcessarMensagemWhatsapp::class, 1);
        $this->assertSame('agendado', $agendamento->fresh()->status);
    }

    public function test_bot_nao_trata_mais_sim_como_confirmacao_sem_pedido(): void
    {
        // Antes, qualquer "sim" com agendamento futuro confirmava sem passar
        // pela IA. Agora, sem pedido aguardando resposta, quem decide é o bot.
        $agendamento = $this->criarAgendamento(['lembrete_enviado' => false]);
        $this->mock(EvolutionApiService::class, fn ($mock) => $mock->shouldReceive('enviarMensagem')->andReturn(true));
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [['type' => 'text', 'text' => 'Certo! Quer marcar outro horário?']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]);

        $this->enviarWebhook($this->tenant, 'sim')->assertOk();

        $this->assertNull($agendamento->fresh()->confirmed_by_client_at);
        $this->assertSame('Certo! Quer marcar outro horário?', $this->ultimaResposta());
    }

    // ── Dois horários, bot desligado, isolamento ───────────────────────────

    public function test_com_dois_pendentes_confirma_o_mais_proximo_e_diz_qual(): void
    {
        Queue::fake();
        $amanha = $this->agendamentoComPedido(horario: '2026-10-15 09:00:00');
        $hoje = $this->agendamentoComPedido(horario: '2026-10-14 15:00:00');

        $this->enviarWebhook($this->tenant, 'sim')->assertOk();

        $this->assertNotNull($hoje->fresh()->confirmed_by_client_at);
        $this->assertNull($amanha->fresh()->confirmed_by_client_at);
        $resposta = $this->ultimaResposta();
        $this->assertStringContainsString('*hoje às 15:00*', $resposta);
        $this->assertStringContainsString('Confirmei o seu horário mais próximo', $resposta);
        $this->assertStringContainsString('amanhã às 09:00', $resposta);
    }

    public function test_resposta_funciona_com_bot_desligado(): void
    {
        Queue::fake();
        $this->tenant->update(['bot_ativo' => false]);
        $agendamento = $this->agendamentoComPedido();

        $this->enviarWebhook($this->tenant, 'confirmo')->assertOk();

        $this->assertNotNull($agendamento->fresh()->confirmed_by_client_at);
    }

    public function test_resposta_so_vale_para_o_proprio_tenant(): void
    {
        Queue::fake();
        $outro = $this->criarTenant('outra-barbearia');
        $doOutro = $this->agendamentoComPedido(tenant: $outro);

        // Sem horário aguardando confirmação neste tenant: vai para o bot.
        $this->enviarWebhook($this->tenant, 'não')->assertOk();
        Queue::assertPushed(ProcessarMensagemWhatsapp::class, 1);
        $this->assertSame('agendado', $doOutro->fresh()->status);

        // No tenant certo, só o horário dele é afetado.
        $deste = $this->agendamentoComPedido();
        $this->enviarWebhook($outro, 'não')->assertOk();
        $this->assertSame('cancelado', $doOutro->fresh()->status);
        $this->assertSame('agendado', $deste->fresh()->status);
    }

    // ── Opt-out ────────────────────────────────────────────────────────────

    public function test_quem_saiu_nao_recebe_lembrete_nao_vira_pendente_nem_alerta(): void
    {
        Queue::fake();
        Cliente::where('tenant_id', $this->tenant->id)->delete();
        Cliente::create([
            'tenant_id' => $this->tenant->id, 'nome' => 'Mariana', 'telefone' => self::TELEFONE,
            'mensagens_automaticas_desativadas_em' => now()->subDay(),
        ]);
        $agendamento = $this->criarAgendamento(['lembrete_enviado' => false], horario: '2026-10-14 11:30:00');
        $agendamento->created_at = Carbon::parse('2026-10-13 18:00:00', self::TZ);
        $agendamento->save();

        EnviarLembretesJob::dispatchSync();
        $this->assertDatabaseMissing('outbound_messages', ['agendamento_id' => $agendamento->id]);
        $this->assertFalse($agendamento->fresh()->lembrete_enviado);

        Carbon::setTestNow(Carbon::parse('2026-10-14 10:45:00', self::TZ));
        AlertarSemConfirmacaoJob::dispatchSync();
        $this->assertNull($agendamento->fresh()->alerta_sem_confirmacao_em);

        $this->enviarWebhook($this->tenant, 'sim')->assertOk();
        Queue::assertPushed(ProcessarMensagemWhatsapp::class, 1);

        $this->hoje()->assertInertia(fn (Assert $page) => $page
            ->where('agenda_hoje.0.confirmacao', 'nao_recebe_lembretes')
            ->where('pendencias', fn ($pendencias) => collect($pendencias)->where('id', 'sem-confirmacao')->isEmpty()));
    }

    public function test_quem_saiu_depois_do_pedido_nao_e_alertado(): void
    {
        $agendamento = $this->agendamentoComPedido(enviadoEm: '2026-10-14 09:00:00');
        Cliente::where('tenant_id', $this->tenant->id)->update(['mensagens_automaticas_desativadas_em' => now()]);
        Carbon::setTestNow(Carbon::parse('2026-10-14 12:30:00', self::TZ));

        AlertarSemConfirmacaoJob::dispatchSync();

        $this->assertNull($agendamento->fresh()->alerta_sem_confirmacao_em);
    }

    // ── Alerta sem confirmação ─────────────────────────────────────────────

    public function test_alerta_dispara_x_horas_antes_uma_unica_vez(): void
    {
        $agendamento = $this->agendamentoComPedido(enviadoEm: '2026-10-14 09:00:00');

        // 11:59: faltam mais de 3h para as 15:00.
        Carbon::setTestNow(Carbon::parse('2026-10-14 11:59:00', self::TZ));
        AlertarSemConfirmacaoJob::dispatchSync();
        $this->assertNull($agendamento->fresh()->alerta_sem_confirmacao_em);

        Carbon::setTestNow(Carbon::parse('2026-10-14 12:00:00', self::TZ));
        AlertarSemConfirmacaoJob::dispatchSync();
        $marcadoEm = $agendamento->fresh()->alerta_sem_confirmacao_em;
        $this->assertNotNull($marcadoEm);

        Carbon::setTestNow(Carbon::parse('2026-10-14 12:10:00', self::TZ));
        AlertarSemConfirmacaoJob::dispatchSync();
        $this->assertEquals($marcadoEm, $agendamento->fresh()->alerta_sem_confirmacao_em);
        $this->assertSame(1, OperationalEvent::where('type', 'appointment_unconfirmed_alert')->count());
    }

    public function test_alerta_respeita_as_horas_configuradas_e_ignora_quem_respondeu(): void
    {
        $this->tenant->update(['configuracoes' => ['regras_agendamento' => ['horas_alerta_sem_confirmacao' => 1]]]);
        $semResposta = $this->agendamentoComPedido(enviadoEm: '2026-10-14 09:00:00');
        $confirmou = $this->agendamentoComPedido(['confirmed_by_client_at' => now()], enviadoEm: '2026-10-14 09:00:00', horario: '2026-10-14 15:30:00');
        $recusou = $this->agendamentoComPedido(['recusado_pelo_cliente_em' => now()], enviadoEm: '2026-10-14 09:00:00', horario: '2026-10-14 15:45:00');

        Carbon::setTestNow(Carbon::parse('2026-10-14 13:00:00', self::TZ));
        AlertarSemConfirmacaoJob::dispatchSync();
        $this->assertNull($semResposta->fresh()->alerta_sem_confirmacao_em);

        Carbon::setTestNow(Carbon::parse('2026-10-14 16:00:00', self::TZ)->subHour()->subMinutes(5));
        AlertarSemConfirmacaoJob::dispatchSync();
        $this->assertNotNull($semResposta->fresh()->alerta_sem_confirmacao_em);
        $this->assertNull($confirmou->fresh()->alerta_sem_confirmacao_em);
        $this->assertNull($recusou->fresh()->alerta_sem_confirmacao_em);
    }

    public function test_alerta_espera_o_cliente_ter_tempo_de_responder(): void
    {
        // Barbearia: lembrete 2h antes, aviso configurado para 3h antes.
        $agendamento = $this->agendamentoComPedido(enviadoEm: '2026-10-14 13:00:00');

        Carbon::setTestNow(Carbon::parse('2026-10-14 13:20:00', self::TZ));
        AlertarSemConfirmacaoJob::dispatchSync();
        $this->assertNull($agendamento->fresh()->alerta_sem_confirmacao_em);

        Carbon::setTestNow(Carbon::parse('2026-10-14 13:30:00', self::TZ));
        AlertarSemConfirmacaoJob::dispatchSync();
        $this->assertNotNull($agendamento->fresh()->alerta_sem_confirmacao_em);
    }

    public function test_alerta_usa_o_fuso_do_estabelecimento(): void
    {
        // Manaus está 1h atrás de São Paulo: 15:00 em Manaus = 16:00 em SP.
        $this->tenant->update(['timezone' => 'America/Manaus']);
        $agendamento = $this->agendamentoComPedido(enviadoEm: '2026-10-14 09:00:00', tz: 'America/Manaus');

        // 12:30 em SP = 11:30 em Manaus: faltam 3h30.
        Carbon::setTestNow(Carbon::parse('2026-10-14 12:30:00', self::TZ));
        AlertarSemConfirmacaoJob::dispatchSync();
        $this->assertNull($agendamento->fresh()->alerta_sem_confirmacao_em);

        // 13:00 em SP = 12:00 em Manaus: exatamente 3h antes.
        Carbon::setTestNow(Carbon::parse('2026-10-14 13:00:00', self::TZ));
        AlertarSemConfirmacaoJob::dispatchSync();
        $this->assertNotNull($agendamento->fresh()->alerta_sem_confirmacao_em);
    }

    public function test_alerta_nao_dispara_depois_que_o_horario_comecou(): void
    {
        $agendamento = $this->agendamentoComPedido(enviadoEm: '2026-10-14 09:00:00');
        Carbon::setTestNow(Carbon::parse('2026-10-14 15:01:00', self::TZ));

        AlertarSemConfirmacaoJob::dispatchSync();

        $this->assertNull($agendamento->fresh()->alerta_sem_confirmacao_em);
    }

    // ── Painel ─────────────────────────────────────────────────────────────

    public function test_tela_hoje_mostra_pendencia_e_selos(): void
    {
        $this->agendamentoComPedido(['cliente_nome' => 'Sem resposta 1', 'alerta_sem_confirmacao_em' => now()], horario: '2026-10-14 15:00:00');
        $this->agendamentoComPedido(['cliente_nome' => 'Sem resposta 2', 'alerta_sem_confirmacao_em' => now(), 'cliente_telefone' => '5551977776666'], horario: '2026-10-14 16:00:00');
        $this->agendamentoComPedido(['cliente_nome' => 'Confirmou', 'confirmed_by_client_at' => now(), 'cliente_telefone' => '5551966665555'], horario: '2026-10-14 17:00:00');
        // Avisado, mas já começou: não entra na pendência.
        $this->agendamentoComPedido(['cliente_nome' => 'Começou', 'alerta_sem_confirmacao_em' => now(), 'cliente_telefone' => '5551955554444'], horario: '2026-10-14 09:30:00');
        // De outro tenant: não aparece.
        $outro = $this->criarTenant('outra-barbearia');
        $this->agendamentoComPedido(['alerta_sem_confirmacao_em' => now()], tenant: $outro);

        $this->hoje()->assertInertia(fn (Assert $page) => $page
            ->has('agenda_hoje', 4)
            ->where('agenda_hoje.0.cliente_nome', 'Começou')
            ->where('agenda_hoje.0.confirmacao', null)
            ->where('agenda_hoje.1.confirmacao', 'sem_confirmacao')
            ->where('agenda_hoje.2.confirmacao', 'sem_confirmacao')
            ->where('agenda_hoje.3.confirmacao', 'confirmou')
            ->where('pendencias', fn ($pendencias) => collect($pendencias)
                ->where('id', 'sem-confirmacao')
                ->where('title', '2 clientes não confirmaram os horários de hoje')
                ->count() === 1));

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->getJson(route('tenant.conversas.notificacoes'))
            ->assertOk()
            ->assertJsonCount(2, 'sem_confirmacao')
            ->assertJsonPath('sem_confirmacao.0.cliente_nome', 'Sem resposta 1')
            ->assertJsonPath('sem_confirmacao.0.hora', '15:00');
    }

    public function test_regras_da_agenda_salvam_as_horas_do_aviso(): void
    {
        $dados = [
            'antecedencia_minima_minutos' => 30, 'antecedencia_maxima_dias' => 30,
            'buffer_entre_agendamentos_minutos' => 0, 'permite_cliente_remarcar' => true,
            'permite_cliente_cancelar' => true, 'politica_cancelamento' => null,
        ];
        $sessao = fn () => $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id]);

        $this->assertSame(3, $this->tenant->horasAlertaSemConfirmacao());

        $sessao()->put(route('tenant.regras-agendamento.update'), $dados + ['horas_alerta_sem_confirmacao' => 6])
            ->assertSessionHasNoErrors();
        $this->assertSame(6, $this->tenant->fresh()->horasAlertaSemConfirmacao());

        // Formulário antigo, sem o campo: mantém o valor salvo.
        $sessao()->put(route('tenant.regras-agendamento.update'), $dados)->assertSessionHasNoErrors();
        $this->assertSame(6, $this->tenant->fresh()->horasAlertaSemConfirmacao());

        $sessao()->put(route('tenant.regras-agendamento.update'), $dados + ['horas_alerta_sem_confirmacao' => 0])
            ->assertSessionHasErrors('horas_alerta_sem_confirmacao');
        $sessao()->put(route('tenant.regras-agendamento.update'), $dados + ['horas_alerta_sem_confirmacao' => 72])
            ->assertSessionHasErrors('horas_alerta_sem_confirmacao');
    }

    // ── Apoio ──────────────────────────────────────────────────────────────

    private function criarTenant(string $slug): Tenant
    {
        $tenant = Tenant::create([
            'nome' => "Tenant {$slug}",
            'slug' => $slug,
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'bot_ativo' => true,
            'whatsapp_conectado' => true,
            'evolution_instance' => "instancia-{$slug}",
            'webhook_token' => "token-{$slug}",
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Mariana', 'telefone' => self::TELEFONE]);

        return $tenant;
    }

    private function criarAgendamento(array $overrides = [], string $horario = '2026-10-14 15:00:00', ?Tenant $tenant = null, string $tz = self::TZ): Agendamento
    {
        $tenant ??= $this->tenant;
        $profissional = Profissional::firstOrCreate(['tenant_id' => $tenant->id, 'nome' => 'Asafe'], ['ativo' => true]);
        $servico = Servico::firstOrCreate(['tenant_id' => $tenant->id, 'nome' => 'Corte'], ['duracao_minutos' => 30, 'ativo' => true]);
        $inicio = Carbon::parse($horario, $tz);

        return Agendamento::create(array_merge([
            'tenant_id' => $tenant->id,
            'cliente_id' => Cliente::where('tenant_id', $tenant->id)->value('id'),
            'cliente_nome' => 'Mariana',
            'cliente_telefone' => self::TELEFONE,
            'profissional_id' => $profissional->id,
            'servico_id' => $servico->id,
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addMinutes(30),
            // Horário de parede do estabelecimento (ver EnviarLembretesJob::inicioNoFuso).
            'data_hora' => $inicio->format('Y-m-d H:i:s'),
            'duracao_minutos' => 30,
            'status' => 'agendado',
            'origem' => 'bot',
        ], $overrides));
    }

    /** Agendamento cujo lembrete (pedido de SIM/NÃO) já foi entregue. */
    private function agendamentoComPedido(array $overrides = [], string $horario = '2026-10-14 15:00:00', string $enviadoEm = '2026-10-14 09:50:00', ?Tenant $tenant = null, string $tz = self::TZ): Agendamento
    {
        $tenant ??= $this->tenant;
        $agendamento = $this->criarAgendamento(array_merge(['lembrete_enviado' => true], $overrides), $horario, $tenant, $tz);

        OutboundMessage::create([
            'tenant_id' => $tenant->id,
            'agendamento_id' => $agendamento->id,
            'telefone' => $agendamento->cliente_telefone,
            'conteudo' => 'Lembrete… Responda SIM para confirmar ou NÃO para cancelar.',
            'purpose' => 'appointment_reminder',
            'idempotency_key' => "appointment-reminder:{$agendamento->id}",
            'status' => OutboundMessage::STATUS_SENT,
            'sent_at' => Carbon::parse($enviadoEm, self::TZ),
        ]);

        return $agendamento;
    }

    private function conversa(?Tenant $tenant = null): Conversa
    {
        $tenant ??= $this->tenant;

        return Conversa::firstOrCreate(
            ['tenant_id' => $tenant->id, 'telefone_cliente' => self::TELEFONE],
            ['cliente_id' => Cliente::where('tenant_id', $tenant->id)->value('id'), 'status_v2' => 'ativa'],
        );
    }

    private function ultimaResposta(): string
    {
        return (string) Mensagem::whereIn('conversa_id', Conversa::where('tenant_id', $this->tenant->id)->pluck('id'))
            ->where('remetente', 'bot')
            ->latest('id')
            ->value('conteudo');
    }

    private function hoje(): TestResponse
    {
        return $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk();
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
