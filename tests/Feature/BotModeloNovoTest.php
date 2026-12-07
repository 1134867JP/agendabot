<?php

namespace Tests\Feature;

use App\Jobs\ProcessarMensagemWhatsapp;
use App\Models\Agendamento;
use App\Models\Conversa;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Tenant;
use App\Models\TokenUsage;
use App\Services\AgendouAgentService;
use App\Services\ConversaSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Fluxos do bot com o modelo novo, com respostas falsas no formato real dele:
 * blocos "thinking" (texto vazio + assinatura) antes do texto ou da ferramenta.
 */
class BotModeloNovoTest extends TestCase
{
    use RefreshDatabase;

    private const MODELO = 'claude-haiku-5-5';

    private const THINKING = ['type' => 'thinking', 'thinking' => '', 'signature' => 'EqQBCkgIBhABGAIiQ-assinatura'];

    private string $data;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.default_provider' => 'claude',
            'ai.fallback_providers' => [],
            'ai.providers.claude.model' => self::MODELO,
            'ai.providers.claude.effort' => 'low',
        ]);
    }

    public function test_barbearia_agenda_com_thinking_antes_da_ferramenta_e_do_texto(): void
    {
        [$tenant, $profissional, $servico] = $this->tenant('barbeiro', 'Asafe', 'Corte', 30);
        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->resposta([self::THINKING, [
                    'type' => 'tool_use',
                    'id' => 'toolu_01',
                    'name' => 'criar_agendamento',
                    'input' => [
                        'cliente_nome' => 'Carlos Silva',
                        'profissional_id' => $profissional->id,
                        'servico_ids' => [$servico->id],
                        'data' => $this->data,
                        'horario' => '10:00',
                    ],
                ]], 'tool_use'))
                ->push($this->resposta([self::THINKING, ['type' => 'text', 'text' => 'Fechado, Carlos! Corte com o Asafe às 10:00. ✂️']])),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $conversa = $this->clienteEnvia($tenant, '5551955000001', 'Sou o Carlos Silva, corte com o Asafe às 10h');

        $this->assertSame('Fechado, Carlos! Corte com o Asafe às 10:00. ✂️', $this->ultimaResposta($conversa));
        $this->assertTrue(Agendamento::where('tenant_id', $tenant->id)->where('cliente_nome', 'Carlos Silva')->exists());

        $requisicoes = $this->requisicoesIa();
        $this->assertCount(2, $requisicoes);
        foreach ($requisicoes as $requisicao) {
            $this->assertSame(self::MODELO, $requisicao['model']);
            $this->assertArrayNotHasKey('temperature', $requisicao);
            $this->assertSame('low', $requisicao['output_config']['effort']);
            $this->assertSame('user', end($requisicao['messages'])['role']);
        }
        // O bloco thinking volta sem alteração junto do resultado da ferramenta.
        $assistente = $requisicoes[1]['messages'][count($requisicoes[1]['messages']) - 2];
        $this->assertSame('assistant', $assistente['role']);
        $this->assertSame(self::THINKING, $assistente['content'][0]);

        // Custo pelo preço do modelo novo: (1300*0.10 + 80*0.50 + 2600*0.01) / 1M por chamada.
        $usos = TokenUsage::where('tenant_id', $tenant->id)->get();
        $this->assertCount(2, $usos);
        $this->assertSame([self::MODELO], $usos->pluck('model')->unique()->values()->all());
        $this->assertEqualsWithDelta(2 * 0.000196, (float) $usos->sum('cost_usd'), 1e-9);
    }

    public function test_quadra_busca_horarios_e_responde_sem_vazar_o_raciocinio(): void
    {
        [$tenant, , $servico] = $this->tenant('quadra', 'Quadra de Futsal', 'Reserva de quadra', 60);
        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push($this->resposta([self::THINKING, [
                    'type' => 'tool_use', 'id' => 'toolu_02', 'name' => 'buscar_slots', 'input' => ['servico_ids' => [$servico->id]],
                ]], 'tool_use'))
                ->push($this->resposta([
                    self::THINKING,
                    ['type' => 'text', 'text' => 'Amanhã a quadra de futsal tem 19:00 e 20:00 livres.'],
                    ['type' => 'text', 'text' => 'Qual prefere? ⚽'],
                ])),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $conversa = $this->clienteEnvia($tenant, '5551955000002', 'Tem quadra de futsal amanhã à noite?');

        $resposta = $this->ultimaResposta($conversa);
        $this->assertStringContainsString('19:00 e 20:00 livres', $resposta);
        $this->assertStringContainsString('Qual prefere?', $resposta);
        $this->assertStringNotContainsString('assinatura', $resposta);
    }

    public function test_recusa_do_modelo_vira_resposta_amigavel_sem_transferir(): void
    {
        [$tenant] = $this->tenant('barbeiro', 'Asafe', 'Corte', 30);
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [],
                'stop_reason' => 'refusal',
                'stop_details' => ['category' => 'general_harms'],
                'usage' => ['input_tokens' => 1500, 'output_tokens' => 0],
            ]),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $conversa = $this->clienteEnvia($tenant, '5551955000003', 'mensagem que o classificador recusa');

        $this->assertSame(AgendouAgentService::RESPOSTA_RECUSA, $this->ultimaResposta($conversa));
        $this->assertNotSame('aguardando_humano', $conversa->fresh()->status_v2);
        // A chamada recusada também é cobrada e entra na conta do tenant.
        $this->assertSame(1500, (int) TokenUsage::where('tenant_id', $tenant->id)->value('input_tokens'));
    }

    public function test_resposta_cortada_no_max_tokens_nao_chega_pela_metade(): void
    {
        [$tenant] = $this->tenant('barbeiro', 'Asafe', 'Corte', 30);
        Http::fake([
            'api.anthropic.com/*' => Http::response($this->resposta(
                [self::THINKING, ['type' => 'text', 'text' => 'Temos horários às 10:00, 10:30 e']],
                'max_tokens',
            )),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $conversa = $this->clienteEnvia($tenant, '5551955000004', 'Quais horários tem amanhã?');

        $this->assertSame(AgendouAgentService::RESPOSTA_CORTADA, $this->ultimaResposta($conversa));
    }

    /** @return array{0: Tenant, 1: Profissional, 2: Servico} */
    private function tenant(string $tipo, string $profissionalNome, string $servicoNome, int $duracao): array
    {
        $tenant = Tenant::create([
            'nome' => $tipo === 'quadra' ? 'Arena Teste' : 'Barbearia Teste',
            'slug' => "modelo-novo-{$tipo}",
            'tipo_servico' => $tipo,
            'ativo' => true,
            'bot_ativo' => true,
            'evolution_instance' => "instancia-{$tipo}",
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        $servico = Servico::create([
            'tenant_id' => $tenant->id,
            'nome' => $servicoNome,
            'valor_min' => 40,
            'valor_max' => 40,
            'duracao_minutos' => $duracao,
            'ativo' => true,
        ]);
        $profissional = Profissional::create(['tenant_id' => $tenant->id, 'nome' => $profissionalNome, 'ativo' => true]);
        $profissional->servicos()->attach($servico->id);
        foreach (range(0, 6) as $dia) {
            $profissional->horarios()->create([
                'dia_semana' => $dia,
                'hora_inicio' => '08:00',
                'hora_fim' => '22:00',
                'duracao_slot' => $duracao,
            ]);
        }
        $this->data = Carbon::now($tenant->resolvedTimezone())->addDays(2)->format('Y-m-d');

        return [$tenant, $profissional, $servico];
    }

    private function resposta(array $content, string $stopReason = 'end_turn'): array
    {
        return [
            'id' => 'msg_'.uniqid(),
            'type' => 'message',
            'role' => 'assistant',
            'model' => self::MODELO,
            'content' => $content,
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 1300, 'output_tokens' => 80, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 2600],
        ];
    }

    private function clienteEnvia(Tenant $tenant, string $telefone, string $texto): Conversa
    {
        $mensagem = app(ConversaSyncService::class)->registrarMensagemRecebida($tenant, $telefone, $texto, 'MSG_'.$telefone, 'Cliente');
        ProcessarMensagemWhatsapp::dispatchSync($tenant, $telefone, $mensagem->id);

        return Conversa::where('tenant_id', $tenant->id)->where('telefone_cliente', $telefone)->firstOrFail();
    }

    private function ultimaResposta(Conversa $conversa): string
    {
        return (string) $conversa->mensagens()->where('remetente', 'bot')->latest('id')->value('conteudo');
    }

    /** @return list<array> */
    private function requisicoesIa(): array
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), 'anthropic.com'))
            ->map(fn ($par) => $par[0]->data())
            ->values()
            ->all();
    }
}
