<?php

namespace Tests\Feature;

use App\Jobs\ReengajarClientesJob;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\OutboundMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ReengajamentoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReengajamentoTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $dono;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->dono = User::factory()->create();
        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Volta', 'slug' => 'barbearia-volta', 'tipo_servico' => 'barbeiro', 'ativo' => true,
            'whatsapp_conectado' => true, 'evolution_instance' => 'barbearia-volta', 'subscription_status' => 'active',
            'configuracoes' => ['reengajamento_ativo' => true, 'reengajamento_dias' => 30],
        ]);
        $this->tenant->users()->attach($this->dono->id, ['papel' => 'admin']);
    }

    private function clienteComVisita(string $nome, int $diasAtras, array $extra = []): Cliente
    {
        $cliente = Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => $nome, 'telefone' => '5499'.str_pad((string) random_int(0, 9999999), 7, '0')]);
        Agendamento::create([
            'tenant_id' => $this->tenant->id, 'cliente_id' => $cliente->id,
            'cliente_nome' => $nome, 'cliente_telefone' => $cliente->telefone,
            'inicio' => now()->subDays($diasAtras), 'fim' => now()->subDays($diasAtras)->addMinutes(30),
            'data_hora' => now()->subDays($diasAtras), 'duracao_minutos' => 30,
            'status' => 'concluido', 'origem' => 'manual', ...$extra,
        ]);

        return $cliente;
    }

    public function test_sumidos_sao_quem_nao_volta_ha_mais_do_prazo_sem_nada_marcado(): void
    {
        $sumido = $this->clienteComVisita('Carlos Sumido', 40);
        $this->clienteComVisita('Recente', 10);
        $comProximo = $this->clienteComVisita('Tem Horário', 50);
        Agendamento::create([
            'tenant_id' => $this->tenant->id, 'cliente_id' => $comProximo->id,
            'cliente_nome' => 'Tem Horário', 'cliente_telefone' => $comProximo->telefone,
            'inicio' => now()->addDays(3), 'fim' => now()->addDays(3)->addMinutes(30),
            'data_hora' => now()->addDays(3), 'duracao_minutos' => 30, 'status' => 'confirmado', 'origem' => 'manual',
        ]);
        $this->clienteComVisita('Faltou', 40, ['no_show' => true]);

        $ids = app(ReengajamentoService::class)->sumidos($this->tenant)->pluck('id')->all();

        $this->assertSame([$sumido->id], $ids);
    }

    public function test_job_convida_uma_vez_por_ausencia(): void
    {
        $cliente = $this->clienteComVisita('Carlos Sumido', 40);

        (new ReengajarClientesJob)->handle(app(ReengajamentoService::class));
        (new ReengajarClientesJob)->handle(app(ReengajamentoService::class));

        $mensagens = OutboundMessage::where('purpose', 'reengagement')->get();
        $this->assertCount(1, $mensagens);
        $this->assertStringContainsString('Oi, Carlos!', $mensagens[0]->conteudo);
        $this->assertStringContainsString('Barbearia Volta', $mensagens[0]->conteudo);
        $this->assertStringEndsWith('responda SAIR.', $mensagens[0]->conteudo);
        $this->assertNotNull($cliente->fresh()->reengajamento_enviado_em);
    }

    public function test_volta_a_convidar_depois_de_nova_ausencia(): void
    {
        $cliente = $this->clienteComVisita('Carlos Sumido', 40);
        $cliente->update(['reengajamento_enviado_em' => now()->subDays(80)]);

        (new ReengajarClientesJob)->handle(app(ReengajamentoService::class));

        $this->assertSame(1, OutboundMessage::where('purpose', 'reengagement')->count());
    }

    public function test_respeita_quem_pediu_para_sair_e_desligado(): void
    {
        $this->clienteComVisita('Saiu', 40)->update(['mensagens_automaticas_desativadas_em' => now()]);
        (new ReengajarClientesJob)->handle(app(ReengajamentoService::class));
        $this->assertSame(0, OutboundMessage::count());

        $this->clienteComVisita('Outro', 40);
        $this->tenant->update(['configuracoes' => ['reengajamento_ativo' => false]]);
        (new ReengajarClientesJob)->handle(app(ReengajamentoService::class));
        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_nao_insiste_em_quem_sumiu_ha_muito_tempo(): void
    {
        $this->clienteComVisita('Antigo', 400);

        (new ReengajarClientesJob)->handle(app(ReengajamentoService::class));

        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_whatsapp_oficial_fica_de_fora_do_automatico(): void
    {
        $this->tenant->update(['whatsapp_provider' => 'meta_cloud']);
        $this->clienteComVisita('Carlos', 40);

        (new ReengajarClientesJob)->handle(app(ReengajamentoService::class));

        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_aba_sumidos_e_botao_chamar_de_volta(): void
    {
        $cliente = $this->clienteComVisita('Carlos Sumido', 40);
        $painel = $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id]);

        $painel->get(route('tenant.clientes.index', ['segmento' => 'sumidos']))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('resumo.sumidos', 1)
                ->where('clientes.data.0.id', $cliente->id)
                ->where('reengajamento.dias', 30));

        $painel->post(route('tenant.clientes.reengajar', $cliente))
            ->assertSessionHas('success', 'Convite enviado para Carlos Sumido.');
        $painel->post(route('tenant.clientes.reengajar', $cliente))
            ->assertSessionHas('erro');

        $this->assertSame(1, OutboundMessage::where('purpose', 'reengagement')->count());
    }

    public function test_nao_convida_cliente_de_outro_estabelecimento(): void
    {
        $outro = Tenant::create(['nome' => 'Outro', 'slug' => 'outro-volta', 'tipo_servico' => 'barbeiro', 'ativo' => true, 'subscription_status' => 'active']);
        $alheio = Cliente::create(['tenant_id' => $outro->id, 'nome' => 'Alheio', 'telefone' => '54911112222']);

        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->post(route('tenant.clientes.reengajar', $alheio))
            ->assertNotFound();
    }

    public function test_salva_configuracao_do_convite(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->put(route('tenant.configuracoes.bot'), [
                'nome_agente' => 'Bia', 'tom_voz' => 'semiformal', 'modo_bot' => 'agendamento',
                'reengajamento_ativo' => true, 'reengajamento_dias' => 45, 'reengajamento_texto' => 'Volta, {nome}!',
            ])->assertSessionHasNoErrors();

        $cfg = $this->tenant->fresh()->reengajamentoConfig();
        $this->assertSame(['ativo' => true, 'dias' => 45, 'texto' => 'Volta, {nome}!'], $cfg);
    }
}
