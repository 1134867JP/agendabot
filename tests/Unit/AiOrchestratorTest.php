<?php

namespace Tests\Unit;

use App\Models\Tenant;
use App\Models\TokenUsage;
use App\Services\AI\AiOrchestrator;
use App\Services\AI\Contracts\AiProviderInterface;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\DTO\AiResponse;
use App\Services\AI\Exceptions\AiLimitExceededException;
use App\Services\AI\Exceptions\AiProviderException;
use App\Services\AI\ProvedoresPermitidos;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

class AiOrchestratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_usa_o_modelo_do_tenant_e_registra_custo_do_claude(): void
    {
        config(['ai.providers.claude.model' => 'claude-haiku-4-5-20251001']);
        $tenant = $this->tenant(['provider' => 'claude', 'models' => ['claude' => 'claude-haiku-4-5']]);

        $claude = new FakeAiProvider('claude', fn (AiRequest $request) => $this->resposta('claude', $request->model, 1000, 500));

        $response = (new AiOrchestrator([$claude]))->processar($tenant, ['messages' => []]);

        $this->assertSame('claude', $response->provider);
        $this->assertSame('claude-haiku-4-5', $response->model);
        $this->assertSame(1, $claude->calls);
        $this->assertDatabaseHas('token_usages', [
            'tenant_id' => $tenant->id,
            'provider' => 'claude',
            'model' => 'claude-haiku-4-5',
            'input_tokens' => 1000,
            'output_tokens' => 500,
        ]);
        // 1000 x US$ 1/M + 500 x US$ 5/M
        $this->assertEqualsWithDelta(0.0035, (float) TokenUsage::first()->cost_usd, 0.00000001);
    }

    public function test_provider_antigo_salvo_no_tenant_cai_no_claude(): void
    {
        config(['ai.providers.claude.model' => 'claude-default']);
        $tenant = $this->tenant([
            'provider' => 'gemini',
            'fallback_providers' => ['groq_qwen', 'openrouter'],
            'models' => ['gemini' => 'gemini-2.5-flash', 'groq' => 'openai/gpt-oss-120b'],
        ]);

        $claude = new FakeAiProvider('claude', fn (AiRequest $request) => $this->resposta('claude', $request->model));
        // Mesmo que alguém registre um provider com nome antigo, ele não é chamado.
        $gemini = new FakeAiProvider('gemini', fn () => throw new \RuntimeException('não deveria chamar'));

        $response = (new AiOrchestrator([$claude, $gemini]))->processar($tenant, ['messages' => []]);

        $this->assertSame('claude', $response->provider);
        $this->assertSame('claude-default', $response->model);
        $this->assertSame(1, $claude->calls);
        $this->assertSame(0, $gemini->calls);
        $this->assertDatabaseHas('token_usages', ['tenant_id' => $tenant->id, 'provider' => 'claude']);
    }

    public function test_env_com_provider_e_fallback_removidos_nao_quebra_e_avisa_uma_vez(): void
    {
        ProvedoresPermitidos::esquecerAvisos();
        config([
            'ai.default_provider' => 'groq_qwen',
            'ai.fallback_providers' => ['groq_gpt_oss', 'cloudflare', 'gemini', 'openrouter'],
        ]);
        config([
            'logging.channels.captura' => ['driver' => 'monolog', 'handler' => TestHandler::class],
            'logging.default' => 'captura',
        ]);
        $tenant = $this->tenant([]);

        $claude = new FakeAiProvider('claude', fn (AiRequest $request) => $this->resposta('claude', $request->model));
        $orquestrador = new AiOrchestrator([$claude]);

        $orquestrador->processar($tenant, ['messages' => []]);
        $orquestrador->processar($tenant, ['messages' => []]);

        $this->assertSame(2, $claude->calls);
        $avisos = collect(Log::channel('captura')->getLogger()->getHandlers()[0]->getRecords())
            ->filter(fn ($registro) => $registro['message'] === 'AI_PROVIDER_REMOVIDO_IGNORADO')
            ->map(fn ($registro) => $registro['context']['provider'])
            ->sort()->values()->all();
        // Um aviso por nome, mesmo com duas chamadas.
        $this->assertSame(['cloudflare', 'gemini', 'groq_gpt_oss', 'groq_qwen', 'openrouter'], $avisos);
        $this->assertSame(['claude'], TokenUsage::pluck('provider')->unique()->values()->all());
    }

    public function test_nao_faz_nova_tentativa_em_erro_de_autenticacao(): void
    {
        $tenant = $this->tenant(['provider' => 'claude']);

        $claude = new FakeAiProvider('claude', function () {
            throw new AiProviderException('unauthorized', 'claude', 401, 'authentication_error', false);
        });

        $this->expectException(AiProviderException::class);

        try {
            (new AiOrchestrator([$claude]))->processar($tenant, ['messages' => []]);
        } finally {
            $this->assertSame(1, $claude->calls);
        }
    }

    public function test_sem_claude_configurado_falha_sem_chamar_outro_provider(): void
    {
        $tenant = $this->tenant(['provider' => 'gemini']);
        $claude = new FakeAiProvider('claude', fn () => throw new \RuntimeException('não deveria chamar'), configurado: false);

        $this->expectException(AiProviderException::class);

        try {
            (new AiOrchestrator([$claude]))->processar($tenant, ['messages' => []]);
        } finally {
            $this->assertSame(0, $claude->calls);
        }
    }

    private function resposta(string $provider, string $model, int $in = 1, int $out = 1): AiResponse
    {
        return new AiResponse(
            $provider,
            $model,
            [['type' => 'text', 'text' => 'ok']],
            'stop',
            [
                'input_tokens' => $in,
                'output_tokens' => $out,
                'cache_creation_input_tokens' => 0,
                'cache_read_input_tokens' => 0,
            ],
            0,
            12,
        );
    }

    public function test_bloqueia_chamada_ao_atingir_limite_mensal_do_tenant(): void
    {
        $tenant = $this->tenant([
            'provider' => 'claude',
            'monthly_token_limit' => 100,
        ]);
        TokenUsage::create([
            'tenant_id' => $tenant->id,
            'provider' => 'claude',
            'model' => 'test',
            'input_tokens' => 80,
            'output_tokens' => 20,
        ]);

        $provider = new FakeAiProvider('claude', fn () => throw new \RuntimeException('não deveria chamar'));

        $this->expectException(AiLimitExceededException::class);

        try {
            (new AiOrchestrator([$provider]))->processar($tenant, ['messages' => []]);
        } finally {
            $this->assertSame(0, $provider->calls);
        }
    }

    private function tenant(array $ai): Tenant
    {
        return Tenant::create([
            'nome' => 'Tenant IA',
            'slug' => 'tenant-ia-'.fake()->unique()->numerify('####'),
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'configuracoes' => ['ai' => $ai],
        ]);
    }
}

class FakeAiProvider implements AiProviderInterface
{
    public int $calls = 0;

    public function __construct(
        private readonly string $providerName,
        private readonly Closure $callback,
        private readonly bool $configurado = true,
    ) {}

    public function name(): string
    {
        return $this->providerName;
    }

    public function configured(): bool
    {
        return $this->configurado;
    }

    public function chat(AiRequest $request): AiResponse
    {
        $this->calls++;

        return ($this->callback)($request);
    }
}
