<?php

namespace Tests\Unit\WhatsApp;

use App\Models\Tenant;
use App\Services\WhatsApp\BotaoResposta;
use App\Services\WhatsApp\EvolutionProvider;
use App\Services\WhatsApp\StatusConexao;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EvolutionProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.evolution.url' => 'https://evolution.test', 'services.evolution.key' => 'chave-teste']);
    }

    private function provider(): EvolutionProvider
    {
        return app(EvolutionProvider::class);
    }

    private function tenant(): Tenant
    {
        return new Tenant(['evolution_instance' => 'inst-a']);
    }

    private function msg(array $over = [], array $key = []): array
    {
        return ['event' => 'messages.upsert', 'data' => array_replace_recursive([
            'key' => array_merge(['remoteJid' => '5551999990000@s.whatsapp.net', 'fromMe' => false, 'id' => 'ABC1'], $key),
            'pushName' => 'Ana',
            'messageType' => 'conversation',
            'message' => ['conversation' => 'Oi'],
        ], $over)];
    }

    public function test_enviar_texto_chama_a_evolution_e_devolve_o_id(): void
    {
        Http::fake(['*/message/sendText/inst-a' => Http::response(['key' => ['id' => 'EVO-1']])]);

        $r = $this->provider()->enviarTexto($this->tenant(), '5551999990000', 'Olá');

        $this->assertTrue($r->sucesso);
        $this->assertSame('EVO-1', $r->idExterno);
        Http::assertSent(fn ($req) => $req['number'] === '5551999990000' && $req['text'] === 'Olá');
    }

    public function test_enviar_texto_falha_devolve_erro(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        $r = $this->provider()->enviarTexto($this->tenant(), '5551999990000', 'Olá');

        $this->assertFalse($r->sucesso);
        $this->assertNotNull($r->erro);
    }

    public function test_botoes_degradam_para_texto_numerado(): void
    {
        Http::fake(['*' => Http::response(['key' => ['id' => 'X']])]);

        $r = $this->provider()->enviarBotoes($this->tenant(), '5551999990000', 'Confirma?', [
            new BotaoResposta('confirm:1', 'SIM'),
            new BotaoResposta('cancel:1', 'NÃO'),
        ]);

        $this->assertTrue($r->sucesso);
        Http::assertSent(fn ($req) => $req['text'] === "Confirma?\n\n1 - SIM\n2 - NÃO");
    }

    public function test_status_traduz_estados(): void
    {
        Http::fake(['*' => Http::response([['name' => 'inst-a', 'connectionStatus' => 'open']])]);

        $status = $this->provider()->status($this->tenant());

        $this->assertInstanceOf(StatusConexao::class, $status);
        $this->assertSame(StatusConexao::CONECTADO, $status->estado);
        $this->assertTrue($status->conectado());
    }

    public function test_normaliza_texto_simples_e_estendido(): void
    {
        $a = $this->provider()->normalizarWebhook($this->msg());
        $this->assertSame('5551999990000', $a->telefone);
        $this->assertSame('Oi', $a->texto);
        $this->assertSame('ABC1', $a->idExterno);
        $this->assertSame('Ana', $a->pushName);
        $this->assertSame('texto', $a->tipo);
        $this->assertFalse($a->fromMe);
        $this->assertNull($a->payloadBotao);

        $b = $this->provider()->normalizarWebhook($this->msg([
            'messageType' => 'extendedTextMessage',
            'message' => ['extendedTextMessage' => ['text' => 'Quero marcar']],
        ]));
        $this->assertSame('Quero marcar', $b->texto);
    }

    public function test_normaliza_audio_e_from_me(): void
    {
        $a = $this->provider()->normalizarWebhook($this->msg(['messageType' => 'audioMessage', 'message' => ['audioMessage' => []]]));
        $this->assertSame('[áudio]', $a->texto);
        $this->assertSame('audio', $a->tipo);

        $b = $this->provider()->normalizarWebhook($this->msg([], ['fromMe' => true]));
        $this->assertTrue($b->fromMe);
    }

    public function test_ignora_grupo_tipo_sem_texto_e_payload_invalido(): void
    {
        $this->assertNull($this->provider()->normalizarWebhook($this->msg([], ['remoteJid' => '1203@g.us'])));
        $this->assertNull($this->provider()->normalizarWebhook($this->msg(['messageType' => 'reactionMessage'])));
        $this->assertNull($this->provider()->normalizarWebhook(['event' => 'messages.upsert']));
    }

    public function test_aceita_data_em_lista(): void
    {
        $payload = $this->msg();
        $payload['data'] = [$payload['data']];

        $this->assertSame('Oi', $this->provider()->normalizarWebhook($payload)->texto);
    }
}
