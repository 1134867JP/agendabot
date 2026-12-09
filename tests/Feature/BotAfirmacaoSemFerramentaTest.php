<?php

namespace Tests\Feature;

use App\Jobs\ProcessarMensagemWhatsapp;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Mensagem;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Tenant;
use App\Services\AgendouAgentService;
use App\Services\ConversaSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * O bot disse "Cancelei seu agendamento" e "17:30 não está disponível" sem chamar
 * ferramenta nenhuma: o agendamento seguiu ativo e o horário estava livre.
 */
class BotAfirmacaoSemFerramentaTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Profissional $asafe;

    private Servico $corte;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Verdade',
            'slug' => 'barbearia-verdade',
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'bot_ativo' => true,
            'evolution_instance' => 'instancia-teste',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        $this->corte = Servico::create(['tenant_id' => $this->tenant->id, 'nome' => 'Corte', 'duracao_minutos' => 30, 'ativo' => true]);
        $this->asafe = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Asafe', 'ativo' => true]);
        $this->asafe->servicos()->attach($this->corte->id);
        for ($dia = 0; $dia <= 6; $dia++) {
            $this->asafe->horarios()->create(['dia_semana' => $dia, 'hora_inicio' => '09:00', 'hora_fim' => '18:00', 'duracao_slot' => 30]);
        }
    }

    public function test_cancelamento_afirmado_sem_ferramenta_volta_ao_modelo_e_e_gravado(): void
    {
        $agendamento = $this->agendamentoDoCliente('5551933000001');

        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->texto('Pronto! Cancelei seu agendamento de amanhã.'))
                ->push($this->ferramenta('cancelar_agendamento'))
                ->push($this->texto('Pronto! Cancelei seu agendamento de amanhã.')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000001', 'cancela', 'Bruno');

        $this->assertSame('cancelado', $agendamento->fresh()->status);
        $segunda = $this->requisicoesIa()[1];
        $aviso = end($segunda['system'])['text'];
        $this->assertStringContainsString('REGRA DESTE TURNO', $aviso);
        $this->assertStringContainsString('cancelar_agendamento', $aviso);
        // O rascunho reprovado não vira fala do assistente: a conversa termina no cliente.
        $this->assertSame(['role' => 'user', 'content' => 'cancela'], end($segunda['messages']));
        $this->assertDatabaseHas('mensagens', ['remetente' => 'bot', 'conteudo' => 'Pronto! Cancelei seu agendamento de amanhã.']);
    }

    public function test_modelo_que_insiste_sem_cancelar_vai_para_a_equipe(): void
    {
        $agendamento = $this->agendamentoDoCliente('5551933000002');

        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->texto('Cancelei seu agendamento!'))
                ->push($this->texto('Seu agendamento foi cancelado.')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000002', 'cancela', 'Bruno');

        $this->assertSame('confirmado', $agendamento->fresh()->status);
        $this->assertDatabaseHas('mensagens', ['remetente' => 'bot', 'conteudo' => AgendouAgentService::RESPOSTA_ACAO_NAO_VERIFICADA]);
        $this->assertDatabaseMissing('mensagens', ['remetente' => 'bot', 'conteudo' => 'Seu agendamento foi cancelado.']);
        $this->assertDatabaseHas('conversas', ['telefone_cliente' => '5551933000002', 'status_v2' => 'aguardando_humano']);
    }

    public function test_indisponivel_sem_consultar_a_agenda_volta_ao_modelo(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->texto('17:30 não aparece disponível. Tenho 14:00 ou 15:00.'))
                ->push($this->ferramenta('buscar_slots', ['servico_ids' => [$this->corte->id]]))
                ->push($this->texto('Tenho 17:30 sim! Qual seu nome?')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000003', 'e 17:30?', 'Bruno');

        $this->assertCount(3, $this->requisicoesIa());
        $this->assertDatabaseHas('mensagens', ['remetente' => 'bot', 'conteudo' => 'Tenho 17:30 sim! Qual seu nome?']);
        $this->assertDatabaseMissing('mensagens', ['remetente' => 'bot', 'conteudo' => '17:30 não aparece disponível. Tenho 14:00 ou 15:00.']);
    }

    public function test_indisponivel_depois_de_consultar_a_agenda_passa(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->ferramenta('buscar_slots', ['servico_ids' => [$this->corte->id]]))
                ->push($this->texto('Esse horário não está disponível. Tenho 14:00.')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000004', 'tem 8h?', 'Bruno');

        $this->assertCount(2, $this->requisicoesIa());
        $this->assertDatabaseHas('mensagens', ['remetente' => 'bot', 'conteudo' => 'Esse horário não está disponível. Tenho 14:00.']);
    }

    public function test_promessa_de_cancelar_nao_e_tratada_como_cancelamento_feito(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response($this->texto('Sem problemas, já cancelo pra você! Qual horário?')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000005', 'oi', 'Bruno');

        $this->assertCount(1, $this->requisicoesIa());
    }

    public function test_buscar_slots_com_data_alem_de_sete_dias_traz_esse_dia(): void
    {
        $tz = $this->tenant->resolvedTimezone();
        $daquiDezDias = Carbon::today($tz)->addDays(10)->format('Y-m-d');

        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->ferramenta('buscar_slots', ['servico_ids' => [$this->corte->id], 'data' => $daquiDezDias]))
                ->push($this->texto('Tenho horários nesse dia.')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000006', 'quero dia '.$daquiDezDias, 'Bruno');

        $toolResult = collect(end($this->requisicoesIa()[1]['messages'])['content'])->firstWhere('type', 'tool_result');
        $slots = json_decode($toolResult['content'], true)['slots'];
        $this->assertStringContainsString($daquiDezDias, $slots);
        $this->assertStringContainsString('17:30', $slots);
        $this->assertStringNotContainsString(Carbon::today($tz)->addDay()->format('Y-m-d'), $slots);
    }

    public function test_buscar_slots_com_data_passada_ou_invalida_explica_o_erro(): void
    {
        $ontem = Carbon::yesterday($this->tenant->resolvedTimezone())->format('Y-m-d');

        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->ferramenta('buscar_slots', ['data' => $ontem]))
                ->push($this->ferramenta('buscar_slots', ['data' => '18/12'], 'toolu_2'))
                ->push($this->texto('Qual dia você prefere?')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000007', 'ontem', 'Bruno');

        $requisicoes = $this->requisicoesIa();
        $passada = json_decode(collect(end($requisicoes[1]['messages'])['content'])->firstWhere('type', 'tool_result')['content'], true);
        $invalida = json_decode(collect(end($requisicoes[2]['messages'])['content'])->firstWhere('type', 'tool_result')['content'], true);
        $this->assertSame('Essa data já passou.', $passada['mensagem']);
        $this->assertSame('data_invalida', $invalida['erro']);
    }

    public function test_horario_oferecido_para_dia_fora_da_consulta_volta_ao_modelo(): void
    {
        // Caso real: a busca cobria 7 dias e o bot ofereceu 14:00, 15:00 e 16:00 em 18/12.
        $tz = $this->tenant->resolvedTimezone();
        $dia = Carbon::today($tz)->addDays(10);

        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->ferramenta('buscar_slots', ['servico_ids' => [$this->corte->id]]))
                ->push($this->texto("Na tarde de {$dia->format('d/m')} tenho *14:00, 15:00 e 16:00* com Asafe. Qual serve?"))
                ->push($this->ferramenta('buscar_slots', ['servico_ids' => [$this->corte->id], 'data' => $dia->format('Y-m-d')], 'toolu_2'))
                ->push($this->texto("Em {$dia->format('d/m')} tenho 14:00, 14:30 e 17:30. Qual serve?")),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000008', 'sexta que vem à tarde', 'Bruno');

        $requisicoes = $this->requisicoesIa();
        $this->assertCount(4, $requisicoes);
        $aviso = end($requisicoes[2]['system'])['text'];
        $this->assertStringContainsString('14:00, 15:00, 16:00', $aviso);
        // Depois da consulta a conversa termina no resultado da ferramenta, não no rascunho.
        $this->assertSame('tool_result', collect(end($requisicoes[2]['messages'])['content'])->first()['type']);
        $this->assertDatabaseHas('mensagens', ['remetente' => 'bot', 'conteudo' => "Em {$dia->format('d/m')} tenho 14:00, 14:30 e 17:30. Qual serve?"]);
    }

    public function test_horario_oferecido_sem_consultar_a_agenda_volta_ao_modelo(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->texto('Tenho 10h e 10h30 amanhã, qual prefere?'))
                ->push($this->texto('Tenho 10h e 10h30 amanhã, qual prefere?')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000009', 'amanhã cedo', 'Bruno');

        $this->assertStringContainsString('10:00, 10:30', end($this->requisicoesIa()[1]['system'])['text']);
        $this->assertDatabaseHas('mensagens', ['remetente' => 'bot', 'conteudo' => AgendouAgentService::RESPOSTA_ACAO_NAO_VERIFICADA]);
    }

    public function test_horario_oferecido_que_veio_da_consulta_passa(): void
    {
        $amanha = Carbon::tomorrow($this->tenant->resolvedTimezone())->format('d/m');

        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->ferramenta('buscar_slots', ['servico_ids' => [$this->corte->id]]))
                ->push($this->texto("Amanhã ({$amanha}) tenho 9h, 9h30 e 17:30. Qual serve?")),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000010', 'amanhã', 'Bruno');

        $this->assertCount(2, $this->requisicoesIa());
    }

    public function test_citar_o_agendamento_do_cliente_ou_o_expediente_nao_e_oferta(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response($this->texto(
                "Você tem um agendamento pendente para sexta, 11/12 às 17:30. Quer confirmar?\nAtendemos das 9h às 18h, horários disponíveis conforme a agenda."
            )),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000011', 'oi', 'Bruno');

        $this->assertCount(1, $this->requisicoesIa());
    }

    public function test_correcao_nao_vira_mensagem_de_corrigir_para_o_cliente(): void
    {
        // Caso real: o cliente disse "Oi", o rascunho afirmou a presença confirmada
        // sem ferramenta e a resposta enviada começou com "Preciso corrigir: ...".
        $this->agendamentoDoCliente('5551933000010');

        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->texto('Oi, Bruno! Confirmei seu agendamento de amanhã às 15:00 ✅'))
                ->push($this->texto('Oi, Bruno! Seu Corte com Asafe é amanhã às 15:00. Posso confirmar sua presença?')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000010', 'Oi', 'Bruno');

        $segunda = $this->requisicoesIa()[1];
        $this->assertSame(['role' => 'user', 'content' => 'Oi'], end($segunda['messages']));
        $this->assertNotContains('assistant', array_column($segunda['messages'], 'role'));

        $aviso = end($segunda['system'])['text'];
        // A regra não cita a resposta descartada: quando citava, o modelo abria
        // com "preciso corrigir o que eu disse" para o cliente.
        $this->assertStringContainsString('REGRA DESTE TURNO', $aviso);
        $this->assertStringNotContainsString('Confirmei seu agendamento de amanhã às 15:00', $aviso);
        $this->assertStringContainsString('Não fale de correção', $aviso);

        $this->assertDatabaseHas('mensagens', ['remetente' => 'bot', 'conteudo' => 'Oi, Bruno! Seu Corte com Asafe é amanhã às 15:00. Posso confirmar sua presença?']);
        $this->assertDatabaseMissing('mensagens', ['remetente' => 'bot', 'conteudo' => 'Oi, Bruno! Confirmei seu agendamento de amanhã às 15:00 ✅']);
    }

    public function test_cancelar_pelo_whatsapp_completa_sem_instabilidade(): void
    {
        // Caso real: "Quero cancelar esse do dia 18" → cancelou e respondeu "Tive uma
        // instabilidade". A ferramenta sem parâmetros voltava como "input": [] e a
        // API real recusa isso com 400; aqui a API falsa faz o mesmo.
        $agendamento = $this->agendamentoDoCliente('5551933000012');
        $chamadas = 0;

        Http::fake([
            'api.anthropic.com/*' => function ($request) use (&$chamadas) {
                $chamadas++;
                if (str_contains($request->body(), '"input":[]')) {
                    return Http::response(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'messages.1.content.0.tool_use.input: Input should be a valid dictionary']], 400);
                }

                return Http::response($chamadas === 1
                    ? $this->ferramenta('cancelar_agendamento')
                    : $this->texto('Pronto, cancelei seu horário de amanhã às 15:00. Quer marcar outro dia?'));
            },
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000012', 'Quero cancelar esse de amanhã', 'Bruno');

        $this->assertSame('cancelado', $agendamento->fresh()->status);
        $this->assertSame(2, $chamadas);
        $resposta = Mensagem::where('remetente', 'bot')->latest('id')->value('conteudo');
        $this->assertSame('Pronto, cancelei seu horário de amanhã às 15:00. Quer marcar outro dia?', $resposta);
        $this->assertDatabaseMissing('conversas', ['telefone_cliente' => '5551933000012', 'status_v2' => 'aguardando_humano']);
    }

    public function test_resposta_que_fala_em_corrigir_vira_a_mensagem_padrao(): void
    {
        $agendamento = $this->agendamentoDoCliente('5551933000013');

        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->texto('Prontinho, seu horário foi cancelado!'))
                ->push($this->ferramenta('cancelar_agendamento'))
                ->push($this->texto('Antes de tudo, preciso corrigir o que eu disse: agora sim o horário foi cancelado.')),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000013', 'Quero cancelar', 'Bruno');

        $this->assertSame('cancelado', $agendamento->fresh()->status);
        $resposta = Mensagem::where('remetente', 'bot')->latest('id')->value('conteudo');
        $this->assertStringStartsWith('Pronto, seu horário de', $resposta);
        $this->assertStringNotContainsString('corrigir', $resposta);
    }

    public function test_ia_fora_do_ar_depois_de_cancelar_avisa_que_cancelou(): void
    {
        $agendamento = $this->agendamentoDoCliente('5551933000011');
        config(['services.ai.fallback_providers' => []]);

        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->ferramenta('cancelar_agendamento'))
                ->push(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']], 529),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->enviar('5551933000011', 'Quero cancelar', 'Bruno');

        $this->assertSame('cancelado', $agendamento->fresh()->status);
        $resposta = Mensagem::where('remetente', 'bot')->latest('id')->value('conteudo');
        $this->assertStringContainsString('foi cancelado', $resposta);
        $this->assertStringEndsWith(AgendouAgentService::RESPOSTA_INSTABILIDADE, $resposta);
        $this->assertDatabaseHas('conversas', ['telefone_cliente' => '5551933000011', 'status_v2' => 'aguardando_humano']);
    }

    private function agendamentoDoCliente(string $telefone): Agendamento
    {
        $cliente = Cliente::create(['tenant_id' => $this->tenant->id, 'telefone' => $telefone, 'nome' => 'Bruno']);
        $inicio = Carbon::tomorrow($this->tenant->resolvedTimezone())->setTime(15, 0);

        return Agendamento::create([
            'tenant_id' => $this->tenant->id,
            'profissional_id' => $this->asafe->id,
            'cliente_id' => $cliente->id,
            'cliente_nome' => 'Bruno',
            'cliente_telefone' => $telefone,
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addMinutes(30),
            'data_hora' => $inicio,
            'duracao_minutos' => 30,
            'status' => 'confirmado',
            'origem' => 'bot',
        ]);
    }

    private function texto(string $texto): array
    {
        return [
            'content' => [['type' => 'text', 'text' => $texto]],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ];
    }

    private function ferramenta(string $nome, array $input = [], string $id = 'toolu_1'): array
    {
        return [
            'content' => [['type' => 'tool_use', 'id' => $id, 'name' => $nome, 'input' => $input ?: new \stdClass]],
            'stop_reason' => 'tool_use',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function requisicoesIa(): array
    {
        return Http::recorded(fn ($r) => str_contains($r->url(), 'anthropic.com'))
            ->map(fn ($par) => $par[0]->data())
            ->values()
            ->all();
    }

    private function enviar(string $telefone, string $texto, ?string $pushName): void
    {
        $mensagem = app(ConversaSyncService::class)->registrarMensagemRecebida($this->tenant, $telefone, $texto, 'MSG_'.$telefone.md5($texto), $pushName);
        ProcessarMensagemWhatsapp::dispatchSync($this->tenant, $telefone, $mensagem->id);
    }
}
