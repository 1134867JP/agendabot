<?php

namespace Tests\Feature;

use App\Jobs\EnviarPushJob;
use App\Jobs\PedirAvaliacoesJob;
use App\Jobs\ProcessarMensagemWhatsapp;
use App\Models\Agendamento;
use App\Models\Avaliacao;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\OutboundMessage;
use App\Models\Profissional;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AvaliacaoService;
use App\Services\WhatsApp\MensagemRecebida;
use App\Services\WhatsApp\ProcessadorMensagemRecebida;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AvaliacaoTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Profissional $profissional;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 15:00', 'America/Sao_Paulo'));
        Queue::fake();

        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Nota', 'slug' => 'barbearia-nota', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'whatsapp_conectado' => true, 'evolution_instance' => 'barbearia-nota', 'subscription_status' => 'active',
            'configuracoes' => ['avaliacao_ativa' => true, 'avaliacao_link_google' => 'https://g.page/r/nota'],
        ]);
        $this->profissional = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'João', 'ativo' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function atendimento(int $minutosDesdeOFim = 90, array $extra = []): Agendamento
    {
        $cliente = Cliente::firstOrCreate(['tenant_id' => $this->tenant->id, 'telefone' => '5554999990000'], ['nome' => 'Carlos Silva']);
        $fim = now()->subMinutes($minutosDesdeOFim);

        return Agendamento::create([
            'tenant_id' => $this->tenant->id, 'cliente_id' => $cliente->id, 'profissional_id' => $this->profissional->id,
            'cliente_nome' => 'Carlos Silva', 'cliente_telefone' => '5554999990000',
            'inicio' => $fim->copy()->subMinutes(30), 'fim' => $fim,
            'data_hora' => $fim->copy()->subMinutes(30), 'duracao_minutos' => 30,
            'status' => 'concluido', 'origem' => 'manual', ...$extra,
        ]);
    }

    private function clienteResponde(string $texto): void
    {
        app(ProcessadorMensagemRecebida::class)->processar(
            $this->tenant->fresh(),
            new MensagemRecebida('5554999990000', $texto, 'msg-'.uniqid(), false),
        );
    }

    public function test_pede_nota_uma_hora_depois_e_so_uma_vez(): void
    {
        $agendamento = $this->atendimento(90);

        (new PedirAvaliacoesJob)->handle(app(AvaliacaoService::class));
        (new PedirAvaliacoesJob)->handle(app(AvaliacaoService::class));

        $pedidos = OutboundMessage::where('purpose', 'review_request')->get();
        $this->assertCount(1, $pedidos);
        $this->assertStringContainsString('Oi, Carlos!', $pedidos[0]->conteudo);
        $this->assertStringContainsString('com João', $pedidos[0]->conteudo);
        $this->assertSame($agendamento->id, Avaliacao::sole()->agendamento_id);
    }

    public function test_nao_pede_cedo_demais_falta_ou_desligado(): void
    {
        $this->atendimento(20);
        $this->atendimento(120, ['no_show' => true, 'cliente_telefone' => '5554988887777']);
        (new PedirAvaliacoesJob)->handle(app(AvaliacaoService::class));
        $this->assertSame(0, Avaliacao::count());

        $this->tenant->update(['configuracoes' => ['avaliacao_ativa' => false]]);
        $this->atendimento(90, ['cliente_telefone' => '5554977776666']);
        (new PedirAvaliacoesJob)->handle(app(AvaliacaoService::class));
        $this->assertSame(0, Avaliacao::count());
    }

    public function test_nao_pede_de_madrugada(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 22:30', 'America/Sao_Paulo'));
        $this->atendimento(90);

        (new PedirAvaliacoesJob)->handle(app(AvaliacaoService::class));

        $this->assertSame(0, Avaliacao::count());
    }

    public function test_extrai_nota_de_formatos_comuns(): void
    {
        $this->assertSame(5, AvaliacaoService::extrairNota('5'));
        $this->assertSame(4, AvaliacaoService::extrairNota(' nota 4 '));
        $this->assertSame(3, AvaliacaoService::extrairNota('3 estrelas'));
        $this->assertSame(5, AvaliacaoService::extrairNota('5/5!'));
        $this->assertSame(4, AvaliacaoService::extrairNota('⭐⭐⭐⭐'));
        $this->assertNull(AvaliacaoService::extrairNota('quero marcar às 5'));
        $this->assertNull(AvaliacaoService::extrairNota('10'));
        $this->assertNull(AvaliacaoService::extrairNota('0'));
    }

    public function test_nota_alta_agradece_e_convida_para_o_google(): void
    {
        $agendamento = $this->atendimento(90);
        app(AvaliacaoService::class)->pedir($agendamento);

        $this->clienteResponde('5');

        $this->assertSame(5, Avaliacao::sole()->nota);
        $resposta = OutboundMessage::where('purpose', 'review_reply')->sole();
        $this->assertStringContainsString('https://g.page/r/nota', $resposta->conteudo);
        Queue::assertNotPushed(ProcessarMensagemWhatsapp::class);
    }

    public function test_nota_baixa_passa_para_a_equipe_e_avisa(): void
    {
        config(['services.webpush.public_key' => 'k', 'services.webpush.private_key' => 'p']);
        Bus::fake([EnviarPushJob::class]);
        $agendamento = $this->atendimento(90);
        app(AvaliacaoService::class)->pedir($agendamento);

        $this->clienteResponde('2');

        $this->assertSame(2, Avaliacao::sole()->nota);
        $this->assertSame('aguardando_humano', Conversa::sole()->status_v2);
        $this->assertStringNotContainsString('g.page', OutboundMessage::where('purpose', 'review_reply')->sole()->conteudo);
        Bus::assertDispatched(EnviarPushJob::class, fn ($job) => $job->notificacao['title'] === 'Avaliação 2 de 5');
    }

    public function test_numero_sem_pedido_pendente_segue_para_o_bot(): void
    {
        $this->clienteResponde('3');

        $this->assertSame(0, OutboundMessage::where('purpose', 'review_reply')->count());
        Queue::assertPushed(ProcessarMensagemWhatsapp::class);
    }

    public function test_numero_depois_de_outra_mensagem_automatica_nao_vira_nota(): void
    {
        $agendamento = $this->atendimento(90);
        app(AvaliacaoService::class)->pedir($agendamento);
        Carbon::setTestNow(now()->addMinutes(5));
        OutboundMessage::create([
            'tenant_id' => $this->tenant->id, 'telefone' => '5554999990000', 'conteudo' => 'Lembrete',
            'purpose' => 'appointment_reminder', 'idempotency_key' => 'x', 'status' => 'sent',
        ]);

        $this->clienteResponde('1');

        $this->assertNull(Avaliacao::sole()->nota);
    }

    public function test_resumo_por_profissional(): void
    {
        foreach ([5, 4, 2] as $i => $nota) {
            $ag = $this->atendimento(90 + $i, ['cliente_telefone' => "555499999000{$i}"]);
            Avaliacao::create([
                'tenant_id' => $this->tenant->id, 'agendamento_id' => $ag->id, 'profissional_id' => $this->profissional->id,
                'telefone' => $ag->cliente_telefone, 'nota' => $nota, 'pedida_em' => now(), 'respondida_em' => now(),
            ]);
        }

        $resumo = app(AvaliacaoService::class)->resumo($this->tenant, now()->subDay(), now()->addDay());

        $this->assertSame(3.7, $resumo['media']);
        $this->assertSame(3, $resumo['total']);
        $this->assertSame([1 => 0, 2 => 1, 3 => 0, 4 => 1, 5 => 1], $resumo['distribuicao']);
        $this->assertSame([['nome' => 'João', 'media' => 3.7, 'total' => 3]], $resumo['por_profissional']);
    }

    public function test_salva_configuracao_e_valida_link(): void
    {
        $dono = User::factory()->create();
        $this->tenant->users()->attach($dono->id, ['papel' => 'admin']);
        $painel = $this->actingAs($dono)->withSession(['tenant_id' => $this->tenant->id]);
        $base = ['nome_agente' => 'Bia', 'tom_voz' => 'semiformal', 'modo_bot' => 'agendamento'];

        $painel->put(route('tenant.configuracoes.bot'), [...$base, 'avaliacao_ativa' => true, 'avaliacao_link_google' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('avaliacao_link_google');

        $painel->put(route('tenant.configuracoes.bot'), [...$base, 'avaliacao_ativa' => true, 'avaliacao_link_google' => 'https://g.page/r/novo'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['ativo' => true, 'link_google' => 'https://g.page/r/novo'], $this->tenant->fresh()->avaliacaoConfig());
    }
}
