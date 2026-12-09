<?php

namespace Tests\Unit;

use App\Services\AI\ClaudeModelo;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\Exceptions\AiProviderException;
use App\Services\AI\Providers\ClaudeProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class ClaudeProviderTest extends TestCase
{
    private const MODELO_ANTIGO = 'claude-haiku-4-5-20251001';

    private const MODELO_NOVO = 'claude-haiku-5-5';

    private const PAYLOAD = [
        'max_tokens' => 1024,
        'temperature' => 0.2,
        'top_p' => 0.9,
        'top_k' => 40,
        'thinking' => ['type' => 'enabled', 'budget_tokens' => 2000],
        'fallbacks' => 'default',
        'system' => [['type' => 'text', 'text' => 'Sistema']],
        'messages' => [
            ['role' => 'user', 'content' => 'Quero agendar amanhã'],
            ['role' => 'assistant', 'content' => 'Claro! Para qual'],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.providers.claude.key' => 'testing-key',
            'ai.providers.claude.base_url' => 'https://api.anthropic.com',
            'ai.providers.claude.effort' => 'low',
        ]);
    }

    public function test_modelo_novo_nao_envia_sampling_budget_nem_prefill_e_envia_effort(): void
    {
        $payload = (new ClaudeProvider)->montarPayload(self::PAYLOAD, self::MODELO_NOVO);

        $this->assertSame(self::MODELO_NOVO, $payload['model']);
        $this->assertArrayNotHasKey('temperature', $payload);
        $this->assertArrayNotHasKey('top_p', $payload);
        $this->assertArrayNotHasKey('top_k', $payload);
        $this->assertArrayNotHasKey('fallbacks', $payload);
        $this->assertSame(['type' => 'adaptive'], $payload['thinking']);
        $this->assertSame(['effort' => 'low'], $payload['output_config']);
        // O raciocínio conta no max_tokens: o teto sobe para não cortar o texto.
        $this->assertSame(4096, $payload['max_tokens']);
        // Prefill (último turno do assistente) é recusado pelo modelo novo.
        $this->assertCount(1, $payload['messages']);
        $this->assertSame('user', $payload['messages'][0]['role']);
    }

    public function test_modelo_antigo_mantem_o_payload_e_nao_envia_effort(): void
    {
        $payload = self::PAYLOAD;
        $payload['output_config'] = ['effort' => 'high'];

        $payload = (new ClaudeProvider)->montarPayload($payload, self::MODELO_ANTIGO);

        $this->assertSame(0.2, $payload['temperature']);
        $this->assertSame(['type' => 'enabled', 'budget_tokens' => 2000], $payload['thinking']);
        $this->assertSame(1024, $payload['max_tokens']);
        $this->assertCount(2, $payload['messages']);
        $this->assertArrayNotHasKey('output_config', $payload);
    }

    public function test_ferramenta_sem_parametros_volta_para_a_api_com_input_objeto(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => 'Pronto, cancelado.']],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])]);

        // Como o histórico chega depois de json_decode(..., true): {} vira [].
        $respostaAnterior = json_decode('{"content":[{"type":"text","text":"Vou cancelar."},{"type":"tool_use","id":"toolu_1","name":"cancelar_agendamento","input":{}}]}', true);
        $this->assertSame([], $respostaAnterior['content'][1]['input']);

        foreach ([self::MODELO_ANTIGO, self::MODELO_NOVO] as $modelo) {
            (new ClaudeProvider)->chat(new AiRequest([
                'max_tokens' => 1024,
                'messages' => [
                    ['role' => 'user', 'content' => 'Quero cancelar'],
                    ['role' => 'assistant', 'content' => $respostaAnterior['content']],
                    ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => '{"sucesso":true}']]],
                ],
            ], $modelo));
        }

        // O corpo que sai de fato precisa ter "input":{} (objeto), nunca "input":[].
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request->body(), '"name":"cancelar_agendamento","input":{}')
            && ! str_contains($request->body(), '"input":[]'));
    }

    public function test_requisicao_real_do_modelo_novo_sai_sem_temperature(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->respostaComThinking('Oi!'))]);

        (new ClaudeProvider)->chat(new AiRequest(self::PAYLOAD, self::MODELO_NOVO));

        Http::assertSent(fn ($request) => $request['model'] === self::MODELO_NOVO
            && ! isset($request['temperature'])
            && $request['output_config']['effort'] === 'low');
    }

    public function test_le_o_texto_mesmo_com_bloco_thinking_antes(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->respostaComThinking('Temos 10:00 e 10:30. Qual prefere?'))]);

        $response = (new ClaudeProvider)->chat(new AiRequest(['messages' => [['role' => 'user', 'content' => 'oi']]], self::MODELO_NOVO));

        $this->assertSame('thinking', $response->content[0]['type']);
        $this->assertSame('Temos 10:00 e 10:30. Qual prefere?', $response->texto());
        $this->assertSame('end_turn', $response->stopReason);
        $this->assertSame(['input_tokens' => 1300, 'output_tokens' => 120, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 2600], $response->usage);
    }

    public function test_texto_junta_varios_blocos_de_texto(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
                ['type' => 'text', 'text' => 'Primeira parte.'],
                ['type' => 'text', 'text' => '   '],
                ['type' => 'text', 'text' => 'Segunda parte.'],
            ],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])]);

        $response = (new ClaudeProvider)->chat(new AiRequest(['messages' => []], self::MODELO_NOVO));

        $this->assertSame("Primeira parte.\n\nSegunda parte.", $response->texto());
    }

    public function test_recusa_volta_sem_conteudo_e_gera_log(): void
    {
        Log::shouldReceive('channel')->with('jobs')->andReturnSelf();
        Log::shouldReceive('warning')->once()->with('AI_CLAUDE_REFUSAL', Mockery::on(
            fn (array $contexto) => $contexto['category'] === 'general_harms' && $contexto['model'] === self::MODELO_NOVO
        ));
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => 'Texto parcial que deve ser descartado']],
            'stop_reason' => 'refusal',
            'stop_details' => ['category' => 'general_harms'],
            'usage' => ['input_tokens' => 900, 'output_tokens' => 3],
        ])]);

        $response = (new ClaudeProvider)->chat(new AiRequest(['messages' => []], self::MODELO_NOVO));

        $this->assertSame('refusal', $response->stopReason);
        $this->assertSame([], $response->content);
        $this->assertSame(900, $response->usage['input_tokens']);
    }

    public function test_resposta_so_com_thinking_e_tratada_como_invalida(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig']],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 50],
        ])]);

        try {
            (new ClaudeProvider)->chat(new AiRequest(['messages' => []], self::MODELO_NOVO));
            $this->fail('Esperava AiProviderException.');
        } catch (AiProviderException $e) {
            $this->assertSame('invalid_response', $e->errorType);
            $this->assertTrue($e->fallbackAllowed);
        }
    }

    public function test_max_tokens_so_com_thinking_volta_para_o_bot_tratar(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig']],
            'stop_reason' => 'max_tokens',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 4096],
        ])]);

        $response = (new ClaudeProvider)->chat(new AiRequest(['messages' => []], self::MODELO_NOVO));

        $this->assertSame('max_tokens', $response->stopReason);
        $this->assertSame('', $response->texto());
    }

    public function test_perfil_de_modelo_fora_da_tabela_segue_a_familia(): void
    {
        $this->assertTrue(ClaudeModelo::para('claude-sonnet-5-5')->raciocinioAdaptativo);
        $this->assertFalse(ClaudeModelo::para('claude-sonnet-5-5')->aceitaSampling);
        $this->assertTrue(ClaudeModelo::para('anthropic.claude-haiku-5-5')->aceitaEffort);
        $this->assertTrue(ClaudeModelo::para('claude-3-5-haiku-latest')->aceitaSampling);
        $this->assertNull(ClaudeModelo::para(self::MODELO_ANTIGO)->effort());
        $this->assertSame(1.3, ClaudeModelo::para(self::MODELO_NOVO)->fatorTokens);

        config(['ai.providers.claude.effort' => 'altissimo']);
        $this->assertSame('low', ClaudeModelo::para(self::MODELO_NOVO)->effort());
    }

    private function respostaComThinking(string $texto): array
    {
        return [
            'id' => 'msg_01',
            'type' => 'message',
            'role' => 'assistant',
            'model' => self::MODELO_NOVO,
            'content' => [
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'EqQBCkgIBhABGAIiQ'],
                ['type' => 'text', 'text' => $texto],
            ],
            'stop_reason' => 'end_turn',
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 1300, 'output_tokens' => 120, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 2600],
        ];
    }
}
