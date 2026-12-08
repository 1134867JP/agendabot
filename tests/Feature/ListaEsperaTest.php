<?php

namespace Tests\Feature;

use App\Jobs\ExpirarOfertasListaEsperaJob;
use App\Jobs\ProcessarListaEsperaJob;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\ListaEspera;
use App\Models\ListaEsperaOferta;
use App\Models\Mensagem;
use App\Models\OutboundMessage;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AgendamentoService;
use App\Services\MetricasRetornoService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Lista de espera: horário cancelado é oferecido por WhatsApp ao primeiro da
 * fila que serve; quem responde SIM dentro do prazo fica com ele.
 */
class ListaEsperaTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Sao_Paulo';

    private const DONO = '5551900000001';

    private const ANA = '5551911111111';

    private const BIA = '5551922222222';

    private const CAIO = '5551933333333';

    private Tenant $tenant;

    private User $admin;

    private Profissional $profissional;

    private Servico $corte;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // 10:00 de quarta-feira em São Paulo.
        Carbon::setTestNow(Carbon::parse('2026-10-14 10:00:00', self::TZ));
        Http::fake(['*' => fn () => Http::response(['key' => ['id' => uniqid('WA_', true)]], 200)]);

        $this->admin = User::factory()->create();
        $this->tenant = $this->criarTenant('barbearia-espera');
        $this->tenant->users()->attach($this->admin->id, ['papel' => 'admin', 'ativo' => true]);
        [$this->profissional, $this->corte] = $this->criarCatalogo($this->tenant);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Oferta ao cancelar ─────────────────────────────────────────────────

    public function test_cancelar_pelo_painel_oferece_ao_primeiro_da_fila(): void
    {
        $ana = $this->naFila('Ana Souza', self::ANA);
        $bia = $this->naFila('Bia', self::BIA);
        $agendamento = $this->agendamento();

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->patch(route('tenant.agendamentos.cancelar', $agendamento))->assertRedirect();

        $oferta = ListaEsperaOferta::sole();
        $this->assertSame($ana->id, $oferta->lista_espera_id);
        $this->assertSame(ListaEsperaOferta::PENDENTE, $oferta->status);
        $this->assertSame(ListaEspera::STATUS_OFERECIDO, $ana->fresh()->status);
        $this->assertSame(ListaEspera::STATUS_AGUARDANDO, $bia->fresh()->status);
        // Prazo padrão: 30 minutos.
        $this->assertSame(30, (int) round(now()->diffInMinutes($oferta->expira_em)));

        $outbound = OutboundMessage::where('purpose', 'waitlist_offer')->sole();
        $this->assertSame(self::ANA, $outbound->telefone);
        $this->assertSame(OutboundMessage::STATUS_SENT, $outbound->status);
        $this->assertStringContainsString('hoje às 15:00 com Asafe', $outbound->conteudo);
        $this->assertStringContainsString('Oi, Ana!', $outbound->conteudo);
        $this->assertStringContainsString('até as 10:30', $outbound->conteudo);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendText/') && $request->data()['number'] === self::ANA);
    }

    public function test_cancelar_pela_pagina_publica_oferece_a_vaga(): void
    {
        $this->naFila('Ana', self::ANA);
        $agendamento = $this->agendamento();
        $agendamento->update(['token_publico_hash' => hash('sha256', str_repeat('a', 40)), 'origem' => 'pagina_publica']);

        $this->postJson("/{$this->tenant->slug}/reserva/".str_repeat('a', 40).'/cancelar')->assertOk();

        $this->assertSame(1, ListaEsperaOferta::count());
    }

    public function test_nao_do_cliente_ao_lembrete_oferece_a_vaga(): void
    {
        $this->naFila('Ana', self::ANA);
        $agendamento = $this->agendamento(['lembrete_enviado' => true]);

        $this->webhook(self::DONO, 'não');

        $this->assertSame('cancelado', $agendamento->fresh()->status);
        $this->assertSame(self::ANA, OutboundMessage::where('purpose', 'waitlist_offer')->sole()->telefone);
    }

    public function test_cancelar_pelo_service_e_editar_status_oferecem_a_vaga(): void
    {
        $this->naFila('Ana', self::ANA);
        $this->naFila('Bia', self::BIA);
        $a = $this->agendamento(horario: '2026-10-14 15:00:00');
        $b = $this->agendamento(horario: '2026-10-14 17:00:00', telefone: '5551900000002');

        app(AgendamentoService::class)->cancelar($a);
        $b->update(['status' => 'cancelado']);

        $this->assertSame(2, ListaEsperaOferta::count());
    }

    public function test_mesmo_cancelamento_processado_duas_vezes_envia_uma_oferta(): void
    {
        $this->naFila('Ana', self::ANA);
        $this->naFila('Bia', self::BIA);
        $agendamento = $this->agendamento();
        $agendamento->update(['status' => 'cancelado']);

        ProcessarListaEsperaJob::dispatchSync($agendamento->id);
        ProcessarListaEsperaJob::dispatchSync($agendamento->id);

        $this->assertSame(1, ListaEsperaOferta::count());
        $this->assertSame(1, OutboundMessage::where('purpose', 'waitlist_offer')->count());
    }

    public function test_banco_recusa_duas_ofertas_pendentes_para_a_mesma_vaga(): void
    {
        $ana = $this->naFila('Ana', self::ANA);
        $bia = $this->naFila('Bia', self::BIA);
        $this->agendamento()->update(['status' => 'cancelado']);
        $oferta = ListaEsperaOferta::sole();

        $this->expectException(QueryException::class);
        ListaEsperaOferta::create($oferta->only(['tenant_id', 'profissional_id', 'vaga_duracao_minutos']) + [
            'lista_espera_id' => $bia->id,
            'vaga_inicio' => $oferta->getRawOriginal('vaga_inicio'),
            'status' => ListaEsperaOferta::PENDENTE,
        ]);
    }

    public function test_so_oferece_a_quem_serve_para_servico_profissional_dia_e_horario(): void
    {
        $outroProf = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Beto', 'ativo' => true]);
        $barba = Servico::create(['tenant_id' => $this->tenant->id, 'nome' => 'Barba', 'duracao_minutos' => 30, 'ativo' => true]);
        $this->profissional->servicos()->attach($this->corte);
        $this->profissional->servicos()->attach($barba);

        $this->naFila('Outro profissional', self::ANA, ['profissional_id' => $outroProf->id]);
        $this->naFila('Dia errado', '5551944444444', ['data_inicial' => '2026-10-15', 'data_final' => '2026-10-16']);
        $this->naFila('Manhã apenas', '5551955555555', ['hora_inicio' => '08:00', 'hora_fim' => '12:00']);
        $this->naFila('Serviço grande demais', '5551966666666', ['servico_id' => Servico::create([
            'tenant_id' => $this->tenant->id, 'nome' => 'Quimica', 'duracao_minutos' => 90, 'ativo' => true,
        ])->id]);
        $serve = $this->naFila('Serve', self::BIA, [
            'profissional_id' => $this->profissional->id, 'servico_id' => $barba->id,
            'data_inicial' => '2026-10-14', 'data_final' => '2026-10-14', 'hora_inicio' => '14:00', 'hora_fim' => '18:00',
        ]);

        $this->agendamento()->update(['status' => 'cancelado']);

        $this->assertSame($serve->id, ListaEsperaOferta::sole()->lista_espera_id);
    }

    public function test_quem_acabou_de_cancelar_nao_recebe_a_propria_vaga(): void
    {
        $this->naFila('Dono do horário', self::DONO);
        $this->agendamento()->update(['status' => 'cancelado']);

        $this->assertSame(0, ListaEsperaOferta::count());
    }

    public function test_horario_ja_ocupado_ou_sem_antecedencia_nao_e_oferecido(): void
    {
        $this->naFila('Ana', self::ANA);

        // Já passou da antecedência mínima (30 min): começa em 20 minutos.
        $this->agendamento(horario: '2026-10-14 10:20:00')->update(['status' => 'cancelado']);
        $this->assertSame(0, ListaEsperaOferta::count());

        // Alguém ocupou o horário antes de o job rodar.
        $cancelado = $this->agendamento(horario: '2026-10-14 16:00:00', telefone: '5551900000009');
        $cancelado->updateQuietly(['status' => 'cancelado']);
        $this->agendamento(horario: '2026-10-14 16:00:00', telefone: '5551900000010');
        ProcessarListaEsperaJob::dispatchSync($cancelado->id);
        $this->assertSame(0, ListaEsperaOferta::count());
    }

    public function test_prazo_da_oferta_vem_das_regras_do_tenant(): void
    {
        $this->tenant->update(['configuracoes' => ['regras_agendamento' => ['minutos_oferta_lista_espera' => 10]]]);
        $this->naFila('Ana', self::ANA);

        $this->agendamento()->update(['status' => 'cancelado']);

        $this->assertSame(10, (int) round(now()->diffInMinutes(ListaEsperaOferta::sole()->expira_em)));
    }

    public function test_regras_da_agenda_salvam_o_prazo_da_oferta(): void
    {
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->put(route('tenant.regras-agendamento.update'), [
                'antecedencia_minima_minutos' => 30, 'antecedencia_maxima_dias' => 30,
                'buffer_entre_agendamentos_minutos' => 0, 'minutos_oferta_lista_espera' => 45,
            ])->assertRedirect();

        $this->assertSame(45, $this->tenant->fresh()->minutosOfertaListaEspera());
    }

    // ── SIM ────────────────────────────────────────────────────────────────

    public function test_sim_dentro_do_prazo_cria_o_agendamento_e_confirma(): void
    {
        $ana = $this->naFila('Ana', self::ANA);
        $cancelado = $this->agendamento();
        $cancelado->update(['status' => 'cancelado']);

        $this->webhook(self::ANA, 'Sim');

        $novo = Agendamento::where('id', '!=', $cancelado->id)->sole();
        $this->assertSame('confirmado', $novo->status);
        $this->assertSame('lista_espera', $novo->origem);
        $this->assertSame($this->profissional->id, $novo->profissional_id);
        $this->assertSame($this->corte->id, $novo->servico_id);
        $this->assertSame('Ana', $novo->cliente_nome);
        $this->assertSame(self::ANA, $novo->cliente_telefone);
        $this->assertSame('2026-10-14 15:00:00', $novo->getRawOriginal('data_hora'));
        $this->assertNotNull($novo->confirmed_by_client_at);
        $ana->refresh();
        $this->assertSame(ListaEspera::STATUS_ATENDIDO, $ana->status);
        $this->assertSame($novo->id, $ana->agendamento_id);
        $this->assertSame(ListaEsperaOferta::ACEITA, ListaEsperaOferta::sole()->status);
        $this->assertStringContainsString('O horário é seu', $this->ultimaResposta(self::ANA));
        $this->assertStringContainsString('hoje às 15:00', $this->ultimaResposta(self::ANA));
    }

    public function test_agendamento_da_lista_conta_como_horario_reaproveitado(): void
    {
        $this->naFila('Ana', self::ANA);
        $cancelado = $this->agendamento(['valor_total' => 50]);
        Carbon::setTestNow(now()->addMinute());
        $cancelado->update(['status' => 'cancelado']);
        Carbon::setTestNow(now()->addMinute());

        $this->webhook(self::ANA, 'sim');

        $metricas = app(MetricasRetornoService::class)->calcular($this->tenant, $this->admin);
        $this->assertSame(1, $metricas['reaproveitados']['quantidade']);
    }

    public function test_sim_repetido_nao_cria_segundo_agendamento(): void
    {
        $this->naFila('Ana', self::ANA);
        $cancelado = $this->agendamento();
        $cancelado->update(['status' => 'cancelado']);

        $this->webhook(self::ANA, 'sim');
        $this->webhook(self::ANA, 'sim');

        $this->assertSame(1, Agendamento::where('origem', 'lista_espera')->count());
    }

    public function test_corrida_so_quem_responde_primeiro_dentro_do_prazo_fica_com_a_vaga(): void
    {
        $ana = $this->naFila('Ana', self::ANA);
        $bia = $this->naFila('Bia', self::BIA);
        $cancelado = $this->agendamento();
        $cancelado->update(['status' => 'cancelado']);

        // Ana não responde a tempo; a oferta passa para a Bia.
        Carbon::setTestNow(now()->addMinutes(31));
        ExpirarOfertasListaEsperaJob::dispatchSync();
        $this->assertSame(ListaEsperaOferta::EXPIRADA, ListaEsperaOferta::where('lista_espera_id', $ana->id)->sole()->status);
        $this->assertSame(ListaEsperaOferta::PENDENTE, ListaEsperaOferta::where('lista_espera_id', $bia->id)->sole()->status);

        // Os dois respondem SIM "ao mesmo tempo": só a Bia (oferta valendo) fica.
        $this->webhook(self::ANA, 'sim');
        $this->webhook(self::BIA, 'sim');

        $ocupados = Agendamento::where('origem', 'lista_espera')->get();
        $this->assertCount(1, $ocupados);
        $this->assertSame(self::BIA, $ocupados->first()->cliente_telefone);
        $this->assertStringContainsString('prazo para responder terminou', $this->ultimaResposta(self::ANA));
        $this->assertStringContainsString('O horário é seu', $this->ultimaResposta(self::BIA));
    }

    public function test_sim_depois_do_prazo_sem_o_job_rodar_expira_e_passa_para_o_proximo(): void
    {
        $this->naFila('Ana', self::ANA);
        $bia = $this->naFila('Bia', self::BIA);
        $this->agendamento()->update(['status' => 'cancelado']);

        Carbon::setTestNow(now()->addMinutes(31));
        $this->webhook(self::ANA, 'sim');

        $this->assertSame(0, Agendamento::where('origem', 'lista_espera')->count());
        $this->assertStringContainsString('prazo para responder terminou', $this->ultimaResposta(self::ANA));
        $this->assertSame(ListaEsperaOferta::PENDENTE, ListaEsperaOferta::where('lista_espera_id', $bia->id)->sole()->status);
    }

    public function test_sim_com_vaga_ocupada_por_outro_caminho_responde_educadamente(): void
    {
        $ana = $this->naFila('Ana', self::ANA);
        $this->agendamento()->update(['status' => 'cancelado']);
        // A recepção marcou outra pessoa nesse horário enquanto a oferta estava aberta.
        $this->agendamento(horario: '2026-10-14 15:00:00', telefone: '5551900000077');

        $this->webhook(self::ANA, 'sim');

        $this->assertSame(0, Agendamento::where('origem', 'lista_espera')->count());
        $this->assertStringContainsString('acabou de ser ocupado', $this->ultimaResposta(self::ANA));
        $this->assertSame(ListaEsperaOferta::PERDIDA, ListaEsperaOferta::sole()->status);
        $this->assertSame(ListaEspera::STATUS_AGUARDANDO, $ana->fresh()->status);
    }

    // ── NÃO e expiração ────────────────────────────────────────────────────

    public function test_nao_passa_a_vaga_para_o_proximo_e_mantem_a_pessoa_na_lista(): void
    {
        $ana = $this->naFila('Ana', self::ANA);
        $bia = $this->naFila('Bia', self::BIA);
        $this->agendamento()->update(['status' => 'cancelado']);

        $this->webhook(self::ANA, 'não');

        $this->assertSame(ListaEsperaOferta::RECUSADA, ListaEsperaOferta::where('lista_espera_id', $ana->id)->sole()->status);
        $this->assertSame(ListaEspera::STATUS_AGUARDANDO, $ana->fresh()->status);
        $this->assertSame(ListaEspera::STATUS_OFERECIDO, $bia->fresh()->status);
        $this->assertSame(self::BIA, OutboundMessage::where('purpose', 'waitlist_offer')->latest('id')->first()->telefone);
        $this->assertStringContainsString('próxima pessoa', $this->ultimaResposta(self::ANA));
    }

    public function test_quem_recusou_nao_recebe_a_mesma_vaga_de_novo(): void
    {
        $this->naFila('Ana', self::ANA);
        $this->agendamento()->update(['status' => 'cancelado']);

        $this->webhook(self::ANA, 'não');

        // Fila esgotada: sem nova oferta e sem loop.
        $this->assertSame(1, ListaEsperaOferta::count());
        $this->assertSame(1, OutboundMessage::where('purpose', 'waitlist_offer')->count());
    }

    public function test_expiracao_oferece_ao_proximo_e_a_fila_esgotada_termina(): void
    {
        $this->naFila('Ana', self::ANA);
        $this->naFila('Bia', self::BIA);
        $this->agendamento()->update(['status' => 'cancelado']);

        Carbon::setTestNow(now()->addMinutes(31));
        ExpirarOfertasListaEsperaJob::dispatchSync();
        ExpirarOfertasListaEsperaJob::dispatchSync(); // idempotente

        $this->assertSame(2, ListaEsperaOferta::count());
        $this->assertSame(self::BIA, OutboundMessage::where('purpose', 'waitlist_offer')->latest('id')->first()->telefone);

        Carbon::setTestNow(now()->addMinutes(31));
        ExpirarOfertasListaEsperaJob::dispatchSync();

        $this->assertSame(2, ListaEsperaOferta::count());
        $this->assertSame(0, ListaEsperaOferta::where('status', ListaEsperaOferta::PENDENTE)->count());
        $this->assertSame(0, ListaEspera::where('status', ListaEspera::STATUS_OFERECIDO)->count());
    }

    public function test_oferta_nunca_vai_alem_do_limite_para_marcar(): void
    {
        $this->naFila('Ana', self::ANA);
        // Começa 10:50; antecedência mínima 30 min: a oferta vale até 10:20, não 10:30.
        $this->agendamento(horario: '2026-10-14 10:50:00')->update(['status' => 'cancelado']);

        $this->assertSame(20, (int) round(now()->diffInMinutes(ListaEsperaOferta::sole()->expira_em)));
    }

    public function test_periodo_vencido_marca_a_entrada_como_expirada(): void
    {
        $vencida = $this->naFila('Ana', self::ANA, ['data_inicial' => '2026-10-10', 'data_final' => '2026-10-13']);
        $hoje = $this->naFila('Bia', self::BIA, ['data_inicial' => '2026-10-14', 'data_final' => '2026-10-14']);

        ExpirarOfertasListaEsperaJob::dispatchSync();

        $this->assertSame(ListaEspera::STATUS_EXPIRADO, $vencida->fresh()->status);
        $this->assertSame(ListaEspera::STATUS_AGUARDANDO, $hoje->fresh()->status);
    }

    // ── Opt-out, fuso e tenants ────────────────────────────────────────────

    public function test_quem_saiu_das_mensagens_automaticas_e_pulado(): void
    {
        $ana = $this->naFila('Ana', self::ANA);
        Cliente::where('telefone', self::ANA)->update(['mensagens_automaticas_desativadas_em' => now()]);
        $bia = $this->naFila('Bia', self::BIA);

        $this->agendamento()->update(['status' => 'cancelado']);

        $this->assertSame(0, OutboundMessage::where('telefone', self::ANA)->count());
        $this->assertSame(ListaEsperaOferta::SEM_ENVIO, ListaEsperaOferta::where('lista_espera_id', $ana->id)->sole()->status);
        $this->assertSame(ListaEspera::STATUS_AGUARDANDO, $ana->fresh()->status);
        $this->assertSame(ListaEspera::STATUS_OFERECIDO, $bia->fresh()->status);
        $this->assertSame(1, OutboundMessage::where('purpose', 'waitlist_offer')->count());
    }

    public function test_opt_out_pelo_telefone_sem_cliente_vinculado_tambem_vale(): void
    {
        Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => 'Com 9', 'telefone' => '5551988887777', 'mensagens_automaticas_desativadas_em' => now()]);
        $this->naFila('Sem o nove', '555188887777');

        $this->agendamento()->update(['status' => 'cancelado']);

        $this->assertSame(0, OutboundMessage::where('purpose', 'waitlist_offer')->count());
    }

    public function test_fuso_do_estabelecimento_na_oferta_e_no_agendamento(): void
    {
        $this->tenant->update(['timezone' => 'America/Manaus']); // UTC-4, uma hora a menos que São Paulo
        // Em Manaus são 09:00; a vaga é às 14:00 locais.
        $this->naFila('Ana', self::ANA);
        $this->agendamento(horario: '2026-10-14 14:00:00', tz: 'America/Manaus')->update(['status' => 'cancelado']);

        $texto = OutboundMessage::where('purpose', 'waitlist_offer')->sole()->conteudo;
        $this->assertStringContainsString('hoje às 14:00', $texto);
        $this->assertStringContainsString('até as 09:30', $texto);

        $this->webhook(self::ANA, 'sim');

        $novo = Agendamento::where('origem', 'lista_espera')->sole();
        $this->assertSame('2026-10-14 14:00:00', $novo->getRawOriginal('data_hora'));
    }

    public function test_outro_tenant_nao_recebe_nem_enxerga_a_lista(): void
    {
        $outro = $this->criarTenant('outra-barbearia');
        $this->criarCatalogo($outro);
        $deles = ListaEspera::create([
            'tenant_id' => $outro->id, 'cliente_nome' => 'Fila de outro', 'cliente_telefone' => self::ANA, 'status' => 'aguardando',
        ]);

        $this->agendamento()->update(['status' => 'cancelado']);

        $this->assertSame(0, ListaEsperaOferta::count());
        $this->assertSame(0, OutboundMessage::where('purpose', 'waitlist_offer')->count());
        $this->assertSame('aguardando', $deles->fresh()->status);

        $painel = $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id]);
        $painel->get(route('tenant.lista-espera.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('entradas', 0));
        $painel->delete(route('tenant.lista-espera.destroy', $deles))->assertForbidden();
        $this->assertSame('aguardando', $deles->fresh()->status);
    }

    public function test_sim_so_vale_para_a_oferta_do_proprio_tenant(): void
    {
        $outro = $this->criarTenant('outra-barbearia');
        [$profOutro] = $this->criarCatalogo($outro);
        $fila = ListaEspera::create([
            'tenant_id' => $outro->id, 'cliente_nome' => 'Ana', 'cliente_telefone' => self::ANA, 'status' => 'oferecido',
        ]);
        ListaEsperaOferta::create([
            'tenant_id' => $outro->id, 'lista_espera_id' => $fila->id, 'profissional_id' => $profOutro->id,
            'vaga_inicio' => '2026-10-14 15:00:00', 'vaga_duracao_minutos' => 30, 'status' => 'pendente',
            'enviada_em' => now(), 'expira_em' => now()->addMinutes(20),
        ]);

        // A mesma pessoa responde SIM no WhatsApp deste tenant, onde não há oferta.
        $this->webhook(self::ANA, 'sim');

        $this->assertSame(0, Agendamento::where('origem', 'lista_espera')->count());
        $this->assertSame('pendente', ListaEsperaOferta::sole()->status);
    }

    // ── Painel ─────────────────────────────────────────────────────────────

    public function test_painel_adiciona_lista_e_remove(): void
    {
        $painel = $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id]);

        $painel->post(route('tenant.lista-espera.store'), [
            'cliente_nome' => 'Maria', 'cliente_telefone' => '(51) 99999-1234',
            'profissional_id' => $this->profissional->id, 'data_inicial' => '2026-10-15',
            'hora_inicio' => '09:00', 'hora_fim' => '12:00',
        ])->assertRedirect();

        $entrada = ListaEspera::sole();
        $this->assertSame('5551999991234', $entrada->cliente_telefone);
        $this->assertSame('2026-10-15', $entrada->data_final->format('Y-m-d'));
        $this->assertSame($this->tenant->id, $entrada->tenant_id);

        $painel->get(route('tenant.lista-espera.index'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Tenant/ListaEspera/Index')
                ->has('entradas', 1)
                ->where('entradas.0.cliente_nome', 'Maria')
                ->where('entradas.0.faixa', '09:00 às 12:00')
                ->where('minutosOferta', 30));

        $painel->delete(route('tenant.lista-espera.destroy', $entrada))->assertRedirect();
        $this->assertSame(ListaEspera::STATUS_CANCELADO, $entrada->fresh()->status);
        $painel->get(route('tenant.lista-espera.index'))->assertInertia(fn ($page) => $page->has('entradas', 0));
    }

    public function test_painel_valida_telefone_e_referencias_de_outro_tenant(): void
    {
        $outro = $this->criarTenant('outra-barbearia');
        [$profOutro] = $this->criarCatalogo($outro);
        $painel = $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id]);

        $painel->post(route('tenant.lista-espera.store'), ['cliente_nome' => 'X', 'cliente_telefone' => '123'])
            ->assertSessionHasErrors('cliente_telefone');
        $painel->post(route('tenant.lista-espera.store'), [
            'cliente_nome' => 'X', 'cliente_telefone' => '51999991234', 'profissional_id' => $profOutro->id,
        ])->assertSessionHasErrors('profissional_id');
        $this->assertSame(0, ListaEspera::count());

        $dados = ['cliente_nome' => 'Y', 'cliente_telefone' => '51999991234'];
        $painel->post(route('tenant.lista-espera.store'), $dados)->assertSessionHasNoErrors();
        $painel->post(route('tenant.lista-espera.store'), $dados)->assertSessionHasErrors('cliente_telefone');
        $this->assertSame(1, ListaEspera::count());
    }

    public function test_remover_quem_esta_com_a_vaga_passa_para_o_proximo(): void
    {
        $ana = $this->naFila('Ana', self::ANA);
        $bia = $this->naFila('Bia', self::BIA);
        $this->agendamento()->update(['status' => 'cancelado']);

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->delete(route('tenant.lista-espera.destroy', $ana))->assertRedirect();

        $this->assertSame(ListaEspera::STATUS_CANCELADO, $ana->fresh()->status);
        $this->assertSame(ListaEspera::STATUS_OFERECIDO, $bia->fresh()->status);
    }

    public function test_profissional_nao_acessa_a_lista_de_espera(): void
    {
        $user = User::factory()->create();
        $this->tenant->users()->attach($user->id, ['papel' => 'profissional', 'ativo' => true]);
        $this->profissional->update(['user_id' => $user->id]);

        $this->actingAs($user)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.lista-espera.index'))->assertForbidden();
    }

    // ── Apoio ──────────────────────────────────────────────────────────────

    private function criarTenant(string $slug): Tenant
    {
        return Tenant::create([
            'nome' => "Barbearia {$slug}", 'slug' => $slug, 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'bot_ativo' => true, 'whatsapp_conectado' => true, 'evolution_instance' => "instancia-{$slug}",
            'webhook_token' => "token-{$slug}", 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
    }

    /** @return array{0: Profissional, 1: Servico} */
    private function criarCatalogo(Tenant $tenant): array
    {
        $profissional = Profissional::create(['tenant_id' => $tenant->id, 'nome' => 'Asafe', 'ativo' => true]);
        for ($dia = 0; $dia <= 6; $dia++) {
            $profissional->horarios()->create(['dia_semana' => $dia, 'hora_inicio' => '08:00', 'hora_fim' => '20:00', 'duracao_slot' => 30]);
        }
        $corte = Servico::create(['tenant_id' => $tenant->id, 'nome' => 'Corte', 'duracao_minutos' => 30, 'ativo' => true]);

        return [$profissional, $corte];
    }

    private function naFila(string $nome, string $telefone, array $extra = []): ListaEspera
    {
        Carbon::setTestNow(now()->addSecond()); // ordem de entrada estável
        Cliente::firstOrCreate(['tenant_id' => $this->tenant->id, 'telefone' => $telefone], ['nome' => $nome]);

        return ListaEspera::create(array_merge([
            'tenant_id' => $this->tenant->id, 'cliente_nome' => $nome, 'cliente_telefone' => $telefone, 'status' => 'aguardando',
        ], $extra));
    }

    private function agendamento(array $extra = [], string $horario = '2026-10-14 15:00:00', string $telefone = self::DONO, string $tz = self::TZ): Agendamento
    {
        $inicio = Carbon::parse($horario, $tz);
        $cliente = Cliente::firstOrCreate(['tenant_id' => $this->tenant->id, 'telefone' => $telefone], ['nome' => 'Dono do horário']);

        return Agendamento::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'cliente_id' => $cliente->id,
            'cliente_nome' => 'Dono do horário',
            'cliente_telefone' => $telefone,
            'profissional_id' => $this->profissional->id,
            'servico_id' => $this->corte->id,
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addMinutes(30),
            'data_hora' => $inicio->format('Y-m-d H:i:s'),
            'duracao_minutos' => 30,
            'status' => 'agendado',
            'origem' => 'bot',
        ], $extra));
    }

    private function webhook(string $telefone, string $texto): TestResponse
    {
        return $this->withHeader('X-Webhook-Token', $this->tenant->webhook_token)
            ->postJson("/webhook/{$this->tenant->slug}", [
                'event' => 'messages.upsert',
                'data' => [
                    'key' => ['remoteJid' => $telefone.'@s.whatsapp.net', 'fromMe' => false, 'id' => 'MSG_'.uniqid('', true)],
                    'messageType' => 'conversation',
                    'message' => ['conversation' => $texto],
                ],
            ])->assertOk();
    }

    private function ultimaResposta(string $telefone): string
    {
        return (string) Mensagem::whereIn('conversa_id', Conversa::where('tenant_id', $this->tenant->id)
            ->whereIn('telefone_cliente', [$telefone])->pluck('id'))
            ->where('remetente', 'bot')->latest('id')->value('conteudo');
    }
}
