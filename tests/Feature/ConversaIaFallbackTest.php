<?php

namespace Tests\Feature;

use App\Jobs\ProcessarMensagemWhatsapp;
use App\Models\Conversa;
use App\Models\Tenant;
use App\Services\ConversaSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * LGPD: mesmo com configuração antiga (provider/fallback de plano gratuito salvos no
 * tenant ou no .env), a conversa é respondida pelo Claude e nenhuma requisição sai
 * para os hosts dos provedores removidos.
 */
class ConversaIaFallbackTest extends TestCase
{
    use RefreshDatabase;

    private const HOSTS_REMOVIDOS = [
        'generativelanguage.googleapis.com',
        'openrouter.ai',
        'api.cloudflare.com',
        'api.groq.com',
    ];

    public function test_tenant_com_provider_antigo_e_respondido_pelo_claude_sem_requisicao_aos_removidos(): void
    {
        config([
            'ai.default_provider' => 'gemini',
            'ai.fallback_providers' => ['groq_qwen', 'openrouter', 'cloudflare'],
            'ai.providers.claude.key' => 'claude-test',
            'ai.providers.claude.base_url' => 'https://api.anthropic.com',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'stop_reason' => 'end_turn',
                'content' => [['type' => 'text', 'text' => 'Olá! Como posso ajudar você?']],
                'usage' => ['input_tokens' => 12, 'output_tokens' => 8],
            ]),
            '*' => Http::response(['status' => 'success']),
        ]);

        $tenant = Tenant::create([
            'nome' => 'Barbearia Antiga',
            'slug' => 'barbearia-antiga',
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'bot_ativo' => true,
            'evolution_instance' => 'instancia-teste',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
            'configuracoes' => [
                'ai' => [
                    'provider' => 'gemini',
                    'fallback_providers' => ['groq'],
                    'models' => ['gemini' => 'gemini-2.5-flash', 'groq' => 'openai/gpt-oss-120b'],
                ],
            ],
        ]);

        $telefone = '5551966000010';
        $mensagem = app(ConversaSyncService::class)->registrarMensagemRecebida(
            $tenant, $telefone, 'Oi, quero agendar um corte', 'FALLBACK_IA_1', 'Cliente Teste',
        );

        ProcessarMensagemWhatsapp::dispatchSync($tenant, $telefone, $mensagem->id);

        $conversa = Conversa::where('tenant_id', $tenant->id)
            ->where('telefone_cliente', $telefone)
            ->firstOrFail();

        $this->assertDatabaseHas('mensagens', [
            'conversa_id' => $conversa->id,
            'remetente' => 'bot',
            'conteudo' => 'Olá! Como posso ajudar você?',
        ]);
        $this->assertDatabaseHas('token_usages', ['tenant_id' => $tenant->id, 'provider' => 'claude']);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.anthropic.com/v1/messages');
        Http::assertNotSent(fn (Request $request) => $this->paraHostRemovido($request));
    }

    private function paraHostRemovido(Request $request): bool
    {
        $host = (string) parse_url($request->url(), PHP_URL_HOST);

        foreach (self::HOSTS_REMOVIDOS as $removido) {
            if ($host === $removido || str_ends_with($host, '.'.$removido)) {
                return true;
            }
        }

        return false;
    }
}
