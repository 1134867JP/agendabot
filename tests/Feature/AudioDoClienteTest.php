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
 * LGPD: áudios do cliente não são transcritos por serviço externo. O bot pede para
 * escrever (sem chamar IA) e o áudio segue visível na conversa para o atendente.
 */
class AudioDoClienteTest extends TestCase
{
    use RefreshDatabase;

    public function test_audio_recebido_pede_para_escrever_sem_chamar_groq_nem_ia(): void
    {
        config(['ai.providers.claude.key' => 'claude-test', 'services.evolution.url' => 'http://evolution.test']);
        Http::preventStrayRequests();
        Http::fake(['evolution.test/*' => Http::response(['status' => 'success'])]);

        $tenant = Tenant::create([
            'nome' => 'Barbearia Áudio',
            'slug' => 'barbearia-audio',
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'bot_ativo' => true,
            'evolution_instance' => 'barbearia-audio',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        $telefone = '5551999999999';
        $mensagem = app(ConversaSyncService::class)->registrarMensagemRecebida(
            $tenant, $telefone, '[áudio]', 'AUDIO-1', 'Cliente', 'audio',
        );

        ProcessarMensagemWhatsapp::dispatchSync($tenant, $telefone, $mensagem->id);

        $conversa = Conversa::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertDatabaseHas('mensagens', ['conversa_id' => $conversa->id, 'remetente' => 'cliente', 'tipo' => 'audio', 'conteudo' => '[áudio]']);
        $this->assertDatabaseHas('mensagens', ['conversa_id' => $conversa->id, 'remetente' => 'bot']);
        $this->assertStringContainsString('escrever', (string) $conversa->mensagens()->where('remetente', 'bot')->value('conteudo'));
        $this->assertDatabaseCount('token_usages', 0);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'groq.com') || str_contains($request->url(), 'anthropic.com'));
    }
}
