<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\OutboundMessage;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AgendamentoPublicoService;
use App\Services\AgendamentoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PaginaPublicaAgendamentoTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Servico $corte;

    private Servico $barba;

    private Profissional $joao;

    private Profissional $pedro;

    private Profissional $lucas;

    /** Status que a Evolution falsa devolve no envio. */
    private int $statusEvolution = 201;

    /** Segunda-feira, 07/12/2026: amanhã (terça) todos atendem das 09:00 às 18:00. */
    private string $amanha = '2026-12-08';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.evolution.url' => 'https://evolution.test', 'services.evolution.key' => 'chave-teste']);
        $this->travelTo(Carbon::parse('2026-12-07 08:00:00', 'America/Sao_Paulo'));
        Http::fake(['https://evolution.test/*' => fn () => Http::response(['key' => ['id' => 'EVO-1']], $this->statusEvolution)]);

        $this->tenant = $this->criarTenant('barbearia-do-ze');
        $this->corte = $this->tenant->servicos()->create(['nome' => 'Corte', 'valor_min' => 40, 'valor_max' => 40, 'duracao_minutos' => 30]);
        $this->barba = $this->tenant->servicos()->create(['nome' => 'Barba', 'valor_min' => 30, 'valor_max' => 30, 'duracao_minutos' => 30]);

        $this->joao = $this->criarProfissional($this->tenant, 'João', [$this->corte->id => ['valor' => 55, 'duracao_minutos' => 45]]);
        $this->pedro = $this->criarProfissional($this->tenant, 'Pedro', [$this->corte->id => [], $this->barba->id => []]);
        // Lucas só faz barba: nunca aparece para corte.
        $this->lucas = $this->criarProfissional($this->tenant, 'Lucas', [$this->barba->id => []]);
    }

    public function test_pagina_mostra_servicos_profissionais_e_precos_sem_dados_de_clientes(): void
    {
        $this->agendamentoExistente($this->joao, '10:00', 'Cliente Secreto');

        $resposta = $this->get('/barbearia-do-ze')->assertOk();

        $resposta->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Publico/Agendar')
            ->where('estabelecimento.nome', 'Barbearia do Zé')
            ->has('servicos', 2)
            ->where('servicos.1.nome', 'Corte')
            ->where('servicos.1.valor_min', 40)
            ->has('profissionais', 3)
            ->where('profissionais.0.nome', 'João')
            ->where('profissionais.0.servicos.0.valor', 55)
            ->where('profissionais.0.servicos.0.duracao_minutos', 45)
            ->where('currentTenant', null)
            ->missing('estabelecimento.id'));
        $resposta->assertDontSee('Cliente Secreto');
        $resposta->assertDontSee('5554999990000');
    }

    public function test_cabecalho_diz_se_esta_aberto_hoje_pelo_expediente_da_equipe(): void
    {
        // Segunda, 08:00: a equipe começa às 09:00.
        $this->get('/barbearia-do-ze')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('estabelecimento.hoje.status', 'abre')
            ->where('estabelecimento.hoje.texto', 'Abre hoje às 09:00'));

        $this->travelTo(Carbon::parse('2026-12-07 12:00:00', 'America/Sao_Paulo'));
        $this->get('/barbearia-do-ze')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('estabelecimento.hoje.status', 'aberto')
            ->where('estabelecimento.hoje.texto', 'Aberto agora · até 18:00'));

        // Domingo ninguém atende.
        $this->travelTo(Carbon::parse('2026-12-06 12:00:00', 'America/Sao_Paulo'));
        $this->get('/barbearia-do-ze')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('estabelecimento.hoje.texto', 'Fechado hoje'));
    }

    public function test_horario_do_negocio_com_almoco_vale_mais_que_o_da_equipe(): void
    {
        $semana = array_fill(0, 7, ['ativo' => false, 'periodos' => []]);
        $semana[1] = ['ativo' => true, 'periodos' => [['abertura' => '08:00', 'fechamento' => '12:00'], ['abertura' => '13:30', 'fechamento' => '20:00']]];
        $this->tenant->update(['configuracoes' => ['horarios_funcionamento_semana' => $semana]]);

        $this->travelTo(Carbon::parse('2026-12-07 12:30:00', 'America/Sao_Paulo'));
        $this->get('/barbearia-do-ze')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('estabelecimento.hoje.texto', 'Volta às 13:30'));

        $this->travelTo(Carbon::parse('2026-12-07 21:00:00', 'America/Sao_Paulo'));
        $this->get('/barbearia-do-ze')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('estabelecimento.hoje.status', 'fechado')
            ->where('estabelecimento.hoje.texto', 'Fechado agora · abriu hoje das 08:00 às 20:00'));
    }

    public function test_botao_de_whatsapp_so_com_numero_conectado(): void
    {
        $this->tenant->update(['telefone_whatsapp' => '(54) 99876-5432']);
        $this->get('/barbearia-do-ze')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('estabelecimento.whatsapp', '5554998765432'));

        $this->tenant->update(['whatsapp_conectado' => false]);
        $this->get('/barbearia-do-ze')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('estabelecimento.whatsapp', null));
    }

    public function test_disponibilidade_usa_o_mesmo_calculo_do_bot_e_nao_expoe_clientes(): void
    {
        $this->agendamentoExistente($this->pedro, '10:00', 'Cliente Secreto');

        $resposta = $this->getJson("/barbearia-do-ze/disponibilidade?servico_id={$this->corte->id}&profissional_id={$this->pedro->id}")
            ->assertOk();

        $bot = app(AgendamentoService::class)->buscarHorariosDisponiveis(
            $this->tenant,
            app(AgendamentoPublicoService::class)->janelaDias($this->tenant),
            [$this->corte->id],
            $this->pedro->id,
        )[$this->pedro->id];

        $dias = collect($resposta->json('dias'))->keyBy('data');
        $this->assertCount(14, $dias);
        foreach ($bot as $data => $horas) {
            $this->assertSame($horas, $dias[$data]['horarios'], "Dia {$data} diferente do bot.");
        }
        $this->assertNotContains('10:00', $dias[$this->amanha]['horarios']);
        $this->assertContains('10:30', $dias[$this->amanha]['horarios']);
        // Domingo ninguém atende.
        $this->assertSame([], $dias['2026-12-13']['horarios']);
        $this->assertStringNotContainsString('Cliente Secreto', $resposta->getContent());
    }

    public function test_qualquer_um_mostra_a_uniao_dos_horarios_de_quem_faz_o_servico(): void
    {
        $this->agendamentoExistente($this->joao, '10:00');

        $horas = collect($this->getJson("/barbearia-do-ze/disponibilidade?servico_id={$this->corte->id}")->json('dias'))
            ->firstWhere('data', $this->amanha)['horarios'];

        // João está ocupado, mas Pedro está livre às 10:00.
        $this->assertContains('10:00', $horas);
        $this->assertSame(array_values(array_unique($horas)), $horas);
    }

    public function test_fluxo_feliz_cria_agendamento_vincula_cliente_e_envia_confirmacao(): void
    {
        $resposta = $this->postJson('/barbearia-do-ze/agendar', $this->dados([
            'profissional_id' => $this->joao->id,
            'nome' => '  Maria   da Silva ',
            'telefone' => '(54) 99999-1234',
        ]))->assertCreated();

        $agendamento = Agendamento::sole();
        $this->assertSame('pagina_publica', $agendamento->origem);
        $this->assertSame($this->joao->id, $agendamento->profissional_id);
        $this->assertSame($this->corte->id, $agendamento->servico_id);
        $this->assertSame('Maria da Silva', $agendamento->cliente_nome);
        $this->assertSame('5554999991234', $agendamento->cliente_telefone);
        $this->assertSame(45, $agendamento->duracao_minutos);
        $this->assertEquals(55, $agendamento->valor_total);
        $this->assertSame("{$this->amanha} 10:00:00", $agendamento->getRawOriginal('data_hora'));

        $cliente = Cliente::sole();
        $this->assertSame($cliente->id, $agendamento->cliente_id);
        $this->assertSame('5554999991234', $cliente->telefone);
        $this->assertSame('Maria da Silva', $cliente->nome);

        // O token só existe no link; o banco guarda o hash.
        preg_match('#/barbearia-do-ze/reserva/([A-Za-z0-9]{40})\?novo=1$#', $resposta->json('redirect'), $m);
        $this->assertNotEmpty($m);
        $this->assertSame(hash('sha256', $m[1]), $agendamento->token_publico_hash);
        $this->assertArrayNotHasKey('token_publico_hash', $agendamento->toArray());

        $mensagem = OutboundMessage::sole();
        $this->assertSame('public_booking_confirmation', $mensagem->purpose);
        $this->assertSame($agendamento->id, $mensagem->agendamento_id);
        $this->assertStringContainsString("/barbearia-do-ze/reserva/{$m[1]}", $mensagem->conteudo);
        $this->assertStringContainsString('10:00', $mensagem->conteudo);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/message/sendText/instancia-barbearia-do-ze')
            && $r['number'] === '5554999991234');

        $this->get("/barbearia-do-ze/reserva/{$m[1]}")
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Publico/Reserva')
                ->where('reserva.hora', '10:00')
                ->where('reserva.profissional', 'João')
                ->where('reserva.servico', 'Corte')
                ->where('reserva.pode_cancelar', true)
                ->where('novo', false));
    }

    public function test_vincula_cliente_existente_do_whatsapp_pelo_telefone_sem_nono_digito(): void
    {
        $existente = Cliente::create(['tenant_id' => $this->tenant->id, 'telefone' => '555499991234', 'nome' => '555499991234']);

        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['telefone' => '54 99999-1234', 'nome' => 'Carlos']))
            ->assertCreated();

        $this->assertSame(1, Cliente::count());
        $this->assertSame($existente->id, Agendamento::sole()->cliente_id);
        $this->assertSame('Carlos', $existente->fresh()->nome, 'Nome provisório (telefone) é trocado pelo nome informado.');
    }

    public function test_horario_ocupado_responde_409_com_mensagem_amigavel(): void
    {
        $this->agendamentoExistente($this->joao, '10:00');

        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['profissional_id' => $this->joao->id]))
            ->assertStatus(409)
            ->assertJsonPath('codigo', 'horario_indisponivel')
            ->assertJsonPath('message', 'Esse horário não está mais livre. Escolha outro, por favor.');

        $this->assertSame(1, Agendamento::count());
        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_rejeita_horario_fora_da_grade_e_antes_da_antecedencia_minima(): void
    {
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['hora' => '10:07']))->assertStatus(409);
        // Hoje 08:00 + 30 min de antecedência: 08:00 já passou da janela.
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['data' => '2026-12-07', 'hora' => '08:00']))->assertStatus(409);
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['data' => '2026-12-30']))->assertStatus(409);

        $this->assertSame(0, Agendamento::count());
    }

    public function test_qualquer_um_escolhe_profissional_livre_que_faz_o_servico(): void
    {
        $this->agendamentoExistente($this->joao, '10:00');

        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['profissional_id' => null]))->assertCreated();

        $novo = Agendamento::where('origem', 'pagina_publica')->sole();
        $this->assertSame($this->pedro->id, $novo->profissional_id, 'João está ocupado e Lucas não faz corte.');
    }

    public function test_qualquer_um_prefere_quem_tem_a_agenda_mais_livre_no_dia(): void
    {
        $this->agendamentoExistente($this->joao, '14:00');
        $this->agendamentoExistente($this->joao, '15:00');
        $this->agendamentoExistente($this->pedro, '16:00');

        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['profissional_id' => null, 'hora' => '11:00']))->assertCreated();

        $this->assertSame($this->pedro->id, Agendamento::where('origem', 'pagina_publica')->sole()->profissional_id);
    }

    public function test_falha_no_envio_da_confirmacao_nao_impede_o_agendamento(): void
    {
        $this->statusEvolution = 500;

        $this->postJson('/barbearia-do-ze/agendar', $this->dados())->assertCreated();

        $this->assertSame(1, Agendamento::count());
        // A mensagem fica registrada como não enviada para a caixa de saída tentar de novo.
        $this->assertNotSame(OutboundMessage::STATUS_SENT, OutboundMessage::sole()->status);
    }

    public function test_sem_whatsapp_conectado_agenda_sem_enviar_mensagem(): void
    {
        $this->tenant->update(['whatsapp_conectado' => false]);

        $this->postJson('/barbearia-do-ze/agendar', $this->dados())->assertCreated();

        $this->assertSame(1, Agendamento::count());
        $this->assertSame(0, OutboundMessage::count());
        Http::assertNothingSent();
    }

    public function test_validacao_de_telefone_nome_e_armadilha_para_robos(): void
    {
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['telefone' => '1234']))
            ->assertStatus(422)->assertJsonValidationErrors('telefone');
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['telefone' => '(00) 99999-1234']))
            ->assertStatus(422)->assertJsonValidationErrors('telefone');
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['nome' => '<script>']))
            ->assertStatus(422)->assertJsonValidationErrors('nome');
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['site' => 'http://spam.example']))
            ->assertStatus(422)->assertJsonValidationErrors('site');

        $this->assertSame(0, Agendamento::count());
        $this->assertSame(0, Cliente::count());
    }

    public function test_limita_reservas_futuras_por_telefone(): void
    {
        foreach (['09:00', '10:00', '11:00'] as $hora) {
            $this->travel(1)->minutes();
            $this->postJson('/barbearia-do-ze/agendar', $this->dados(['hora' => $hora]))->assertCreated();
        }

        $this->travel(2)->minutes();
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['hora' => '13:00']))
            ->assertStatus(422)->assertJsonValidationErrors('telefone');
        $this->assertSame(3, Agendamento::count());
    }

    public function test_rate_limit_nas_rotas_de_gravacao(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/barbearia-do-ze/agendar', $this->dados(['telefone' => '1']))->assertStatus(422);
        }

        $this->postJson('/barbearia-do-ze/agendar', $this->dados())
            ->assertStatus(429)
            ->assertJsonPath('message', 'Muitas tentativas seguidas. Aguarde um minuto e tente de novo.');
        $this->assertSame(0, Agendamento::count());
    }

    public function test_slug_reservado_e_slug_inexistente_respondem_404(): void
    {
        $this->get('/agendar')->assertNotFound();
        $this->get('/nao-existe-xyz')->assertNotFound();
        $this->postJson('/nao-existe-xyz/agendar', $this->dados())->assertNotFound();
    }

    public function test_tenant_inativo_responde_404(): void
    {
        $this->tenant->update(['ativo' => false]);

        $this->get('/barbearia-do-ze')->assertNotFound();
        $this->getJson("/barbearia-do-ze/disponibilidade?servico_id={$this->corte->id}")->assertNotFound();
        $this->postJson('/barbearia-do-ze/agendar', $this->dados())->assertNotFound();
        $this->assertSame(0, Agendamento::count());
    }

    public function test_assinatura_vencida_ou_modo_triagem_mostram_pagina_amigavel_e_nao_agendam(): void
    {
        foreach ([
            ['subscription_status' => 'trial', 'trial_ends_at' => now()->subDay()],
            ['subscription_status' => 'blocked'],
            ['modo_bot' => 'triagem'],
        ] as $estado) {
            $tenant = $this->criarTenant('estado-'.count(Tenant::all()));
            $this->criarProfissional($tenant, 'Ana', []);
            $tenant->servicos()->create(['nome' => 'Corte', 'duracao_minutos' => 30]);
            $tenant->update($estado);

            $this->get("/{$tenant->slug}")
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('Publico/Indisponivel')
                    ->where('estabelecimento.nome', 'Barbearia do Zé'));
            $this->postJson("/{$tenant->slug}/agendar", $this->dados())->assertNotFound();
        }

        // Isento de cobrança continua aceitando, mesmo bloqueado.
        $this->tenant->update(['subscription_status' => 'blocked', 'isento_cobranca' => true]);
        $this->get('/barbearia-do-ze')->assertInertia(fn (AssertableInertia $page) => $page->component('Publico/Agendar'));
    }

    public function test_link_da_pagina_mostra_o_nome_do_estabelecimento_na_previa(): void
    {
        $this->get('/barbearia-do-ze')->assertOk()
            ->assertSee('<meta property="og:title" content="Agende na Barbearia do Zé">', false);
    }

    public function test_reserva_baixa_arquivo_de_agenda_com_o_horario_certo(): void
    {
        $token = $this->agendarPelaPagina();

        $this->get("/barbearia-do-ze/reserva/{$token}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('reserva.inicio_utc', '20261208T130000Z')
            ->where('reserva.fim_utc', fn ($fim) => $fim > '20261208T130000Z'));

        $resposta = $this->get("/barbearia-do-ze/reserva/{$token}/agenda.ics")->assertOk();
        $this->assertStringContainsString('text/calendar', $resposta->headers->get('Content-Type'));
        $ics = $resposta->getContent();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('Barbearia do Zé', str_replace("\r\n ", '', $ics));
        $this->assertStringContainsString('STATUS:CONFIRMED', $ics);
        $this->assertStringContainsString('DTSTART:20261208T130000Z', $ics);
        foreach (explode("\r\n", $ics) as $linha) {
            $this->assertLessThanOrEqual(75, strlen($linha));
        }

        $this->get('/barbearia-do-ze/reserva/'.str_repeat('a', 40).'/agenda.ics')->assertNotFound();
    }

    public function test_cancelar_com_token_libera_o_horario(): void
    {
        $token = $this->agendarPelaPagina();

        $this->postJson("/barbearia-do-ze/reserva/{$token}/cancelar")->assertOk();

        $this->assertSame('cancelado', Agendamento::sole()->status);
        $this->get("/barbearia-do-ze/reserva/{$token}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('reserva.status', 'cancelado')
            ->where('reserva.pode_cancelar', false)
            ->where('reserva.pode_remarcar', false));
        $this->postJson("/barbearia-do-ze/reserva/{$token}/cancelar")->assertStatus(409);

        $horas = collect($this->getJson("/barbearia-do-ze/disponibilidade?servico_id={$this->corte->id}&profissional_id={$this->joao->id}")->json('dias'))
            ->firstWhere('data', $this->amanha)['horarios'];
        $this->assertContains('10:00', $horas);
    }

    public function test_cancelar_e_remarcar_respeitam_as_regras_do_estabelecimento(): void
    {
        $token = $this->agendarPelaPagina();
        $this->tenant->update(['configuracoes' => ['regras_agendamento' => [
            'permite_cliente_cancelar' => false,
            'permite_cliente_remarcar' => false,
        ]]]);

        $this->postJson("/barbearia-do-ze/reserva/{$token}/cancelar")->assertStatus(409);
        $this->postJson("/barbearia-do-ze/reserva/{$token}/remarcar", ['data' => $this->amanha, 'hora' => '15:00'])->assertStatus(409);
        $this->assertSame('agendado', Agendamento::sole()->status);
    }

    public function test_nao_cancela_atendimento_que_ja_passou(): void
    {
        $token = $this->agendarPelaPagina();
        $this->travelTo(Carbon::parse("{$this->amanha} 10:30:00", 'America/Sao_Paulo'));

        $this->postJson("/barbearia-do-ze/reserva/{$token}/cancelar")->assertStatus(409);
        $this->assertSame('agendado', Agendamento::sole()->status);
    }

    public function test_remarcar_com_token_troca_o_horario_e_avisa_no_whatsapp(): void
    {
        $token = $this->agendarPelaPagina();
        $agendamento = Agendamento::sole();
        $agendamento->update(['lembrete_enviado' => true]);

        $dias = collect($this->getJson("/barbearia-do-ze/reserva/{$token}/disponibilidade")->assertOk()->json('dias'));
        $this->assertContains('15:00', $dias->firstWhere('data', '2026-12-09')['horarios']);

        $this->postJson("/barbearia-do-ze/reserva/{$token}/remarcar", ['data' => '2026-12-09', 'hora' => '15:00'])->assertOk();

        $agendamento->refresh();
        $this->assertSame('2026-12-09 15:00:00', $agendamento->getRawOriginal('data_hora'));
        $this->assertSame($this->joao->id, $agendamento->profissional_id);
        $this->assertSame(45, $agendamento->duracao_minutos);
        $this->assertFalse($agendamento->lembrete_enviado);
        $this->assertSame(1, OutboundMessage::where('purpose', 'public_booking_rescheduled')->count());
    }

    public function test_remarcar_para_horario_ocupado_responde_409(): void
    {
        $token = $this->agendarPelaPagina();
        $this->agendamentoExistente($this->joao, '15:00');

        $this->postJson("/barbearia-do-ze/reserva/{$token}/remarcar", ['data' => $this->amanha, 'hora' => '15:00'])
            ->assertStatus(409)
            ->assertJsonPath('codigo', 'horario_indisponivel');
        $this->assertSame("{$this->amanha} 10:00:00", Agendamento::where('origem', 'pagina_publica')->sole()->getRawOriginal('data_hora'));
    }

    public function test_token_invalido_responde_404(): void
    {
        $this->agendarPelaPagina();
        $falso = str_repeat('a', 40);

        $this->get("/barbearia-do-ze/reserva/{$falso}")->assertNotFound();
        $this->postJson("/barbearia-do-ze/reserva/{$falso}/cancelar")->assertNotFound();
        $this->postJson("/barbearia-do-ze/reserva/{$falso}/remarcar", ['data' => $this->amanha, 'hora' => '15:00'])->assertNotFound();
        $this->get('/barbearia-do-ze/reserva/curto')->assertNotFound();
        $this->assertSame('agendado', Agendamento::sole()->status);
    }

    public function test_isolamento_entre_estabelecimentos(): void
    {
        $token = $this->agendarPelaPagina();
        $outro = $this->criarTenant('outra-barbearia');
        $servicoOutro = $outro->servicos()->create(['nome' => 'Corte VIP', 'duracao_minutos' => 30]);
        $profissionalOutro = $this->criarProfissional($outro, 'Rafa', []);

        // Token de um estabelecimento não abre reserva no outro.
        $this->get("/outra-barbearia/reserva/{$token}")->assertNotFound();
        $this->postJson("/outra-barbearia/reserva/{$token}/cancelar")->assertNotFound();

        // Serviço e profissional de outro estabelecimento são recusados.
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['servico_id' => $servicoOutro->id]))
            ->assertStatus(422)->assertJsonValidationErrors('servico_id');
        $this->postJson('/barbearia-do-ze/agendar', $this->dados(['profissional_id' => $profissionalOutro->id]))
            ->assertStatus(422)->assertJsonValidationErrors('profissional_id');
        $this->getJson("/barbearia-do-ze/disponibilidade?servico_id={$servicoOutro->id}")->assertStatus(422);

        // O cliente da página é do tenant da página, mesmo com telefone igual em outro tenant.
        Cliente::create(['tenant_id' => $outro->id, 'telefone' => '5554988887777', 'nome' => 'Cliente do Outro']);
        $this->postJson('/outra-barbearia/agendar', $this->dados([
            'servico_id' => $servicoOutro->id,
            'profissional_id' => $profissionalOutro->id,
            'telefone' => '(54) 98888-7777',
            'nome' => 'Bruno',
        ]))->assertCreated();
        $this->assertSame(0, Cliente::where('tenant_id', $this->tenant->id)->where('telefone', '5554988887777')->count());
        $this->assertSame('Cliente do Outro', Cliente::where('tenant_id', $outro->id)->sole()->nome);
        $this->assertSame($outro->id, Agendamento::where('cliente_nome', 'Bruno')->sole()->tenant_id);
    }

    public function test_dono_ve_o_link_publico_nas_configuracoes(): void
    {
        $dono = User::factory()->create();
        $this->tenant->users()->attach($dono->id, ['papel' => 'admin']);

        $this->actingAs($dono)
            ->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.configuracoes.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('paginaPublica.url', url('/barbearia-do-ze'))
                ->where('paginaPublica.motivo_indisponivel', null));

        $this->tenant->update(['modo_bot' => 'triagem']);
        $this->actingAs($dono)
            ->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.configuracoes.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('paginaPublica.motivo_indisponivel', fn ($motivo) => str_contains($motivo, 'triagem')));
    }

    private function agendarPelaPagina(): string
    {
        $redirect = $this->postJson('/barbearia-do-ze/agendar', $this->dados(['profissional_id' => $this->joao->id]))
            ->assertCreated()
            ->json('redirect');
        preg_match('#/reserva/([A-Za-z0-9]{40})#', $redirect, $m);

        return $m[1];
    }

    private function dados(array $extra = []): array
    {
        return array_merge([
            'servico_id' => $this->corte->id,
            'profissional_id' => $this->joao->id,
            'data' => $this->amanha,
            'hora' => '10:00',
            'nome' => 'Maria',
            'telefone' => '(54) 99999-1234',
        ], $extra);
    }

    private function criarTenant(string $slug): Tenant
    {
        return Tenant::create([
            'nome' => 'Barbearia do Zé',
            'slug' => $slug,
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
            'evolution_instance' => "instancia-{$slug}",
            'whatsapp_conectado' => true,
        ]);
    }

    private function criarProfissional(Tenant $tenant, string $nome, array $servicos): Profissional
    {
        $profissional = Profissional::create(['tenant_id' => $tenant->id, 'nome' => $nome, 'ativo' => true]);
        $profissional->servicos()->sync($servicos);
        for ($dia = 1; $dia <= 6; $dia++) {
            $profissional->horarios()->create(['dia_semana' => $dia, 'hora_inicio' => '09:00', 'hora_fim' => '18:00', 'duracao_slot' => 30]);
        }

        return $profissional;
    }

    private function agendamentoExistente(Profissional $profissional, string $hora, string $nome = 'Outro Cliente'): Agendamento
    {
        $inicio = Carbon::parse("{$this->amanha} {$hora}", 'America/Sao_Paulo');

        return Agendamento::create([
            'tenant_id' => $profissional->tenant_id,
            'profissional_id' => $profissional->id,
            'servico_id' => $this->corte->id,
            'cliente_nome' => $nome,
            'cliente_telefone' => '5554999990000',
            'data_hora' => $inicio,
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addMinutes(30),
            'duracao_minutos' => 30,
            'status' => 'agendado',
            'origem' => 'bot',
        ]);
    }
}
