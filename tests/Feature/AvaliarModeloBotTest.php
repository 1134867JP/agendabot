<?php

namespace Tests\Feature;

use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Tenant;
use App\Models\TokenUsage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AvaliarModeloBotTest extends TestCase
{
    use RefreshDatabase;

    private const ANTIGO = 'claude-haiku-4-5-20251001';

    private const NOVO = 'claude-haiku-5-5';

    protected function setUp(): void
    {
        parent::setUp();

        // Fixa o nível: o ambiente pode ter CLAUDE_BOT_EFFORT definido.
        config(['ai.providers.claude.effort' => 'low']);
    }

    public function test_compara_dois_modelos_e_desfaz_os_dados_do_cenario(): void
    {
        Http::fake([
            'api.anthropic.com/*' => fn (Request $request) => Http::response($this->respostaFalsa($request->data())),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->artisan('bot:avaliar-modelo', [
            '--modelo' => [self::ANTIGO.','.self::NOVO],
            '--cenarios' => 'barbearia_tudo_junto,barbearia_fora_do_escopo',
        ])
            ->expectsOutputToContain('Resumo por modelo')
            ->expectsOutputToContain('2/2 (100%)')
            ->expectsOutputToContain('Custo por conversa de '.self::NOVO)
            ->assertSuccessful();

        $requisicoes = Http::recorded(fn ($request) => str_contains($request->url(), 'anthropic.com'))
            ->map(fn ($par) => $par[0]->data());
        $antigo = $requisicoes->where('model', self::ANTIGO);
        $novo = $requisicoes->where('model', self::NOVO);
        // Cada modelo: 2 chamadas no agendamento (ferramenta + texto) e 1 fora do escopo.
        $this->assertCount(3, $antigo);
        $this->assertCount(3, $novo);
        $this->assertTrue($antigo->every(fn ($r) => ! isset($r['output_config'])));
        $this->assertTrue($novo->every(fn ($r) => ($r['output_config']['effort'] ?? null) === 'low' && ! isset($r['temperature'])));

        // Nada do que a avaliação criou fica no banco.
        $this->assertSame(0, Tenant::where('slug', 'like', 'avaliacao-modelo-%')->count());
        $this->assertSame(0, TokenUsage::count());
    }

    public function test_cenario_que_falha_aparece_como_falha(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [], 'stop_reason' => 'refusal', 'stop_details' => ['category' => 'general_harms'],
                'usage' => ['input_tokens' => 100, 'output_tokens' => 0],
            ]),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->artisan('bot:avaliar-modelo', ['--modelo' => [self::NOVO], '--cenarios' => 'quadra_tudo_junto'])
            ->expectsOutputToContain('recusa do modelo')
            ->expectsOutputToContain('0/1 (0%)')
            ->assertFailed();
    }

    public function test_sem_chave_da_anthropic_nao_roda(): void
    {
        config(['ai.providers.claude.key' => null]);
        Http::fake();

        $this->artisan('bot:avaliar-modelo', ['--modelo' => [self::NOVO]])
            ->expectsOutputToContain('CLAUDE_API_KEY não está configurada')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_cenario_ou_effort_desconhecido_e_recusado(): void
    {
        $this->artisan('bot:avaliar-modelo', ['--cenarios' => 'inexistente'])
            ->expectsOutputToContain('Cenário desconhecido: inexistente')
            ->assertExitCode(2);

        $this->artisan('bot:avaliar-modelo', ['--effort' => 'altissimo'])
            ->expectsOutputToContain('Effort inválido')
            ->assertExitCode(2);
    }

    /** Imita o formato real: o modelo novo manda um bloco thinking antes do conteúdo. */
    private function respostaFalsa(array $payload): array
    {
        $ultima = end($payload['messages']);
        $novo = $payload['model'] === self::NOVO;

        if (is_array($ultima['content'])) {
            $conteudo = [['type' => 'text', 'text' => 'Agendado! Corte com o Asafe amanhã às 15:00. ✂️']];
            $stop = 'end_turn';
        } elseif (str_contains($ultima['content'], 'Asafe')) {
            $tenant = Tenant::where('slug', 'like', 'avaliacao-modelo-barbearia-%')->latest('id')->firstOrFail();
            $conteudo = [[
                'type' => 'tool_use',
                'id' => 'toolu_'.uniqid(),
                'name' => 'criar_agendamento',
                'input' => [
                    'cliente_nome' => 'Carlos Silva',
                    'profissional_id' => Profissional::where('tenant_id', $tenant->id)->where('nome', 'Asafe')->value('id'),
                    'servico_ids' => [Servico::where('tenant_id', $tenant->id)->value('id')],
                    'data' => Carbon::tomorrow($tenant->resolvedTimezone())->format('Y-m-d'),
                    'horario' => '15:00',
                ],
            ]];
            $stop = 'tool_use';
        } else {
            $conteudo = [['type' => 'text', 'text' => 'Não tenho essa informação, mas posso te ajudar a marcar um horário! 😊']];
            $stop = 'end_turn';
        }

        if ($novo) {
            array_unshift($conteudo, ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig']);
        }

        return [
            'content' => $conteudo,
            'stop_reason' => $stop,
            'usage' => ['input_tokens' => $novo ? 1300 : 1000, 'output_tokens' => $novo ? 130 : 100, 'cache_read_input_tokens' => 0],
        ];
    }
}
