<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Profissional;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AgendamentoService;
use App\Services\ConfirmacaoPresencaService;
use App\Services\ConversaSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** `cancelado_em` é gravado em todo caminho que cancela um agendamento. */
class CanceladoEmTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private Profissional $profissional;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-07 10:00:00', 'America/Sao_Paulo'));

        $this->admin = User::factory()->create();
        $this->tenant = Tenant::create([
            'nome' => 'Barbearia Cancelamentos',
            'slug' => 'barbearia-cancelamentos',
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
            'bot_ativo' => true,
            'evolution_instance' => 'instancia-teste',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);
        $this->tenant->users()->attach($this->admin->id, ['papel' => 'admin', 'ativo' => true]);
        $this->profissional = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'João', 'ativo' => true]);
        for ($dia = 0; $dia <= 6; $dia++) {
            $this->profissional->horarios()->create(['dia_semana' => $dia, 'hora_inicio' => '08:00', 'hora_fim' => '20:00', 'duracao_slot' => 30]);
        }
    }

    public function test_cancelar_pelo_painel_grava_o_momento(): void
    {
        $agendamento = $this->agendamento();

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->patch(route('tenant.agendamentos.cancelar', $agendamento))
            ->assertRedirect();

        $agendamento->refresh();
        $this->assertSame('cancelado', $agendamento->status);
        $this->assertTrue($agendamento->cancelado_em->equalTo(now()));
    }

    public function test_cancelar_de_novo_mantem_o_primeiro_momento(): void
    {
        $agendamento = $this->agendamento();
        $service = app(AgendamentoService::class);

        $service->cancelar($agendamento);
        $primeiro = $agendamento->fresh()->cancelado_em;
        $this->travel(2)->hours();
        $service->cancelar($agendamento->fresh());

        $this->assertTrue($agendamento->fresh()->cancelado_em->equalTo($primeiro));
    }

    public function test_mudar_status_para_cancelado_na_edicao_grava_e_reativar_limpa(): void
    {
        $agendamento = $this->agendamento();
        $dados = [
            'cliente_nome' => 'Cliente',
            'cliente_telefone' => '5554999990000',
            'inicio' => '2026-12-09 10:00:00',
            'fim' => '2026-12-09 10:30:00',
        ];

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->put(route('tenant.agendamentos.update', $agendamento), [...$dados, 'status' => 'cancelado'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($agendamento->fresh()->cancelado_em);

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenant->id])
            ->put(route('tenant.agendamentos.update', $agendamento), [...$dados, 'status' => 'confirmado'])
            ->assertSessionHasNoErrors();
        $this->assertNull($agendamento->fresh()->cancelado_em);
    }

    public function test_cliente_responde_nao_pelo_whatsapp_e_o_cancelamento_fica_registrado(): void
    {
        $telefone = '5551988000001';
        $cliente = Cliente::create(['tenant_id' => $this->tenant->id, 'telefone' => $telefone, 'nome' => 'Cliente']);
        // O "não" só cancela direto quando responde ao pedido de confirmação do lembrete.
        $agendamento = $this->agendamento(['cliente_id' => $cliente->id, 'cliente_telefone' => $telefone, 'lembrete_enviado' => true]);
        Http::fake(['*' => Http::response(['status' => 'success'], 200)]);

        $mensagem = app(ConversaSyncService::class)->registrarMensagemRecebida(
            $this->tenant, $telefone, 'não', 'MSG_CANCELA_1', 'Cliente'
        );
        $this->assertTrue(app(ConfirmacaoPresencaService::class)->tratarRespostaDoCliente($this->tenant, $mensagem));

        $agendamento->refresh();
        $this->assertSame('cancelado', $agendamento->status);
        $this->assertNotNull($agendamento->cancelado_em);
    }

    private function agendamento(array $extra = []): Agendamento
    {
        $inicio = Carbon::parse('2026-12-09 10:00:00', 'America/Sao_Paulo');

        return Agendamento::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'profissional_id' => $this->profissional->id,
            'cliente_nome' => 'Cliente',
            'cliente_telefone' => '5554999990000',
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addMinutes(30),
            'data_hora' => $inicio,
            'duracao_minutos' => 30,
            'status' => 'confirmado',
            'origem' => 'bot',
        ], $extra));
    }
}
