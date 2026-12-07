<?php

namespace Tests\Unit;

use App\Models\Agendamento;
use App\Models\Profissional;
use App\Models\Recurso;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MetricasRetornoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MetricasRetornoServiceTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Sao_Paulo';

    private Tenant $tenant;

    private Profissional $joao;

    private Profissional $pedro;

    private MetricasRetornoService $service;

    protected function setUp(): void
    {
        parent::setUp();

        // Meio de dezembro, meio-dia em São Paulo.
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00', self::TZ));

        $this->tenant = $this->criarTenant('barbearia-metricas');
        $this->joao = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'João', 'ativo' => true]);
        $this->pedro = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Pedro', 'ativo' => true]);
        $this->service = app(MetricasRetornoService::class);
    }

    public function test_sem_dados_retorna_nulo_para_mostrar_sem_dados_ainda(): void
    {
        $m = $this->service->calcular($this->tenant);

        $this->assertNull($m['faltas']['taxa']);
        $this->assertNull($m['faltas']['taxa_anterior']);
        $this->assertSame(0, $m['faltas']['base']);
        $this->assertNull($m['confirmacao']['taxa']);
        $this->assertSame(0, $m['cancelamentos']['total']);
        $this->assertNull($m['cancelamentos']['taxa_em_cima_da_hora']);
        $this->assertNull($m['reaproveitados']['quantidade']);
        $this->assertNull($m['receita_recuperada']['valor']);
        $this->assertSame('2026-12-01', $m['mes']['inicio']);
        $this->assertSame('dezembro de 2026', $m['mes']['rotulo']);
        $this->assertSame('novembro', $m['mes']['rotulo_anterior']);
    }

    public function test_taxa_de_faltas_considera_so_atendimentos_que_ja_passaram_e_ignora_cancelados(): void
    {
        $this->agendamento('2026-12-02 10:00', ['no_show' => true, 'status' => 'concluido']);
        $this->agendamento('2026-12-03 10:00', ['status' => 'concluido']);
        $this->agendamento('2026-12-15 11:30'); // já começou hoje, sem baixa
        $this->agendamento('2026-12-15 15:00'); // ainda vai acontecer
        $this->agendamento('2026-12-04 10:00', ['status' => 'cancelado', 'no_show' => true]);
        // Mês anterior: 1 falta em 2.
        $this->agendamento('2026-11-10 10:00', ['no_show' => true, 'status' => 'concluido']);
        $this->agendamento('2026-11-11 10:00', ['status' => 'concluido']);

        $m = $this->service->calcular($this->tenant);

        $this->assertSame(1, $m['faltas']['quantidade']);
        $this->assertSame(3, $m['faltas']['base']);
        $this->assertSame(33.3, $m['faltas']['taxa']);
        $this->assertSame(50.0, $m['faltas']['taxa_anterior']);
    }

    public function test_agendamento_as_22h30_do_ultimo_dia_do_mes_em_sp_conta_no_mes_do_estabelecimento(): void
    {
        // 1º de dezembro, 10h em SP. 30/11 22:30 em SP já é 01/12 01:30 em UTC.
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00', self::TZ));

        $this->agendamento('2026-11-30 22:30', ['no_show' => true, 'status' => 'concluido']);
        // Mesmo horário em um agendamento só com `inicio` (agenda por recurso).
        $this->agendamento('2026-11-30 22:30', ['status' => 'concluido', 'profissional_id' => null, 'data_hora' => null]);
        $this->agendamento('2026-12-01 00:30', ['status' => 'concluido']);

        $m = $this->service->calcular($this->tenant);

        $this->assertSame(1, $m['faltas']['base']);
        $this->assertSame(0.0, $m['faltas']['taxa']);
        $this->assertSame(50.0, $m['faltas']['taxa_anterior']);
    }

    public function test_virada_do_mes_usa_o_fuso_do_proprio_estabelecimento(): void
    {
        $tenant = $this->criarTenant('barbearia-manaus', 'America/Manaus');
        $profissional = Profissional::create(['tenant_id' => $tenant->id, 'nome' => 'Ana', 'ativo' => true]);
        // 01/12 00:30 em SP ainda é 30/11 23:30 em Manaus.
        $this->travelTo(Carbon::parse('2026-12-01 00:30:00', self::TZ));

        $this->agendamento('2026-11-30 22:30', ['tenant_id' => $tenant->id, 'profissional_id' => $profissional->id, 'no_show' => true, 'status' => 'concluido'], 'America/Manaus');

        $m = $this->service->calcular($tenant);

        $this->assertSame('2026-11-01', $m['mes']['inicio']);
        $this->assertSame(100.0, $m['faltas']['taxa']);
    }

    public function test_taxa_de_confirmacao_conta_so_quem_recebeu_lembrete(): void
    {
        $this->agendamento('2026-12-16 10:00', ['lembrete_enviado' => true, 'confirmed_by_client_at' => now()]);
        $this->agendamento('2026-12-16 11:00', ['confirmation_sent_at' => now(), 'confirmed_by_client_at' => now()]);
        $this->agendamento('2026-12-16 12:00', ['lembrete_enviado' => true]);
        // Recebeu o pedido de confirmação e respondeu NÃO (cancelou).
        $this->agendamento('2026-12-16 13:00', ['confirmation_sent_at' => now(), 'status' => 'cancelado']);
        // Confirmou sem ter recebido lembrete: fora da base.
        $this->agendamento('2026-12-16 14:00', ['confirmed_by_client_at' => now()]);
        $this->agendamento('2026-12-16 15:00');

        $m = $this->service->calcular($this->tenant);

        $this->assertSame(2, $m['confirmacao']['quantidade']);
        $this->assertSame(4, $m['confirmacao']['base']);
        $this->assertSame(50.0, $m['confirmacao']['taxa']);
        $this->assertNull($m['confirmacao']['taxa_anterior']);
    }

    public function test_cancelamentos_separam_antecedencia_em_cima_da_hora_e_registros_antigos(): void
    {
        $this->cancelado('2026-12-10 10:00', canceladoEm: '2026-12-08 10:00'); // 48h antes
        $this->cancelado('2026-12-10 11:00', canceladoEm: '2026-12-09 11:00'); // exatamente 24h: no prazo
        $this->cancelado('2026-12-10 12:00', canceladoEm: '2026-12-10 10:00'); // 2h antes
        $this->cancelado('2026-12-10 13:00', canceladoEm: '2026-12-10 13:30'); // depois do horário
        $this->cancelado('2026-12-10 14:00', canceladoEm: null); // antes da coluna existir

        $m = $this->service->calcular($this->tenant)['cancelamentos'];

        $this->assertSame(24, $m['horas_regra']);
        $this->assertSame(5, $m['total']);
        $this->assertSame(2, $m['com_antecedencia']);
        $this->assertSame(2, $m['em_cima_da_hora']);
        $this->assertSame(1, $m['sem_registro']);
        $this->assertSame(50.0, $m['taxa_em_cima_da_hora']);
    }

    public function test_cancelamentos_usam_a_regra_de_antecedencia_do_estabelecimento(): void
    {
        $this->tenant->update(['configuracoes' => ['regras_agendamento' => ['cancelamento_antecedencia_horas' => 72]]]);
        $this->cancelado('2026-12-10 10:00', canceladoEm: '2026-12-08 10:00');

        $m = $this->service->calcular($this->tenant->fresh())['cancelamentos'];

        $this->assertSame(72, $m['horas_regra']);
        $this->assertSame(0, $m['com_antecedencia']);
        $this->assertSame(1, $m['em_cima_da_hora']);
    }

    public function test_horario_cancelado_ocupado_de_novo_conta_como_reaproveitado_e_receita_recuperada(): void
    {
        // Reaproveitado: mesmo profissional, mesmo horário, marcado depois do cancelamento.
        $this->cancelado('2026-12-10 10:00', canceladoEm: '2026-12-05 09:00');
        $this->agendamento('2026-12-10 10:00', ['valor_total' => 50], criadoEm: '2026-12-06 09:00');

        // Outro profissional no mesmo horário: não ocupou o horário liberado.
        $this->cancelado('2026-12-11 10:00', canceladoEm: '2026-12-05 09:00');
        $this->agendamento('2026-12-11 10:00', ['valor_total' => 70, 'profissional_id' => $this->pedro->id], criadoEm: '2026-12-06 09:00');

        // Marcado antes do cancelamento (encaixe com sobreposição parcial): não conta.
        $this->cancelado('2026-12-12 14:00', canceladoEm: '2026-12-07 09:00');
        $this->agendamento('2026-12-12 14:15', ['valor_total' => 90], criadoEm: '2026-12-06 09:00');

        // Um agendamento de 1h ocupa dois horários de 30min cancelados: receita entra uma vez.
        $this->cancelado('2026-12-13 15:00', canceladoEm: '2026-12-05 09:00');
        $this->cancelado('2026-12-13 15:30', canceladoEm: '2026-12-05 09:00');
        $this->agendamento('2026-12-13 15:00', ['valor_total' => 80, 'duracao' => 60], criadoEm: '2026-12-06 09:00');

        // Ocupado de novo, mas o cliente faltou: horário reaproveitado, sem receita.
        $this->cancelado('2026-12-14 09:00', canceladoEm: '2026-12-05 09:00');
        $this->agendamento('2026-12-14 09:00', ['valor_total' => 40, 'no_show' => true, 'status' => 'concluido'], criadoEm: '2026-12-06 09:00');

        // Cancelamento antigo (sem cancelado_em): vale "marcado depois do cancelado".
        $this->cancelado('2026-12-14 10:00', canceladoEm: null, criadoEm: '2026-12-01 09:00');
        $this->agendamento('2026-12-14 10:00', ['valor_total' => 30], criadoEm: '2026-12-02 09:00');

        // Agenda por recurso (quadra), sem profissional.
        $quadra = Recurso::create(['tenant_id' => $this->tenant->id, 'nome' => 'Quadra 1', 'ativo' => true]);
        $semProfissional = ['profissional_id' => null, 'recurso_id' => $quadra->id, 'data_hora' => null];
        $this->cancelado('2026-12-14 19:00', canceladoEm: '2026-12-05 09:00', extra: $semProfissional);
        $this->agendamento('2026-12-14 19:00', [...$semProfissional, 'valor_total' => 120], criadoEm: '2026-12-06 09:00');

        // Mês anterior.
        $this->cancelado('2026-11-20 10:00', canceladoEm: '2026-11-18 09:00');
        $this->agendamento('2026-11-20 10:00', ['valor_total' => 45, 'status' => 'concluido'], criadoEm: '2026-11-19 09:00');

        $m = $this->service->calcular($this->tenant);

        $this->assertSame(8, $m['reaproveitados']['cancelados']);
        $this->assertSame(6, $m['reaproveitados']['quantidade']);
        $this->assertSame(1, $m['reaproveitados']['quantidade_anterior']);
        $this->assertSame(280.0, $m['receita_recuperada']['valor']); // 50 + 80 + 30 + 120
        $this->assertSame(45.0, $m['receita_recuperada']['valor_anterior']);
    }

    public function test_profissional_ve_so_as_proprias_metricas(): void
    {
        $user = User::factory()->create();
        $this->tenant->users()->attach($user->id, ['papel' => 'profissional', 'ativo' => true]);
        $this->joao->update(['user_id' => $user->id]);

        $this->agendamento('2026-12-02 10:00', ['no_show' => true, 'status' => 'concluido']);
        $this->agendamento('2026-12-02 10:00', ['profissional_id' => $this->pedro->id, 'status' => 'concluido']);
        $this->agendamento('2026-12-03 10:00', ['profissional_id' => $this->pedro->id, 'status' => 'concluido']);
        $this->cancelado('2026-12-10 10:00', canceladoEm: '2026-12-05 09:00', extra: ['profissional_id' => $this->pedro->id]);
        $this->agendamento('2026-12-10 10:00', ['profissional_id' => $this->pedro->id, 'valor_total' => 50], criadoEm: '2026-12-06 09:00');

        $doJoao = $this->service->calcular($this->tenant, $user);
        $this->assertSame(1, $doJoao['faltas']['base']);
        $this->assertSame(100.0, $doJoao['faltas']['taxa']);
        $this->assertSame(0, $doJoao['cancelamentos']['total']);
        $this->assertNull($doJoao['reaproveitados']['quantidade']);
        $this->assertNull($doJoao['receita_recuperada']['valor']);

        $admin = User::factory()->create();
        $this->tenant->users()->attach($admin->id, ['papel' => 'admin', 'ativo' => true]);
        $todos = $this->service->calcular($this->tenant, $admin);
        $this->assertSame(4, $todos['faltas']['base']);
        $this->assertSame(1, $todos['reaproveitados']['quantidade']);
        $this->assertSame(50.0, $todos['receita_recuperada']['valor']);
    }

    public function test_dados_de_outro_estabelecimento_nao_entram(): void
    {
        $outro = $this->criarTenant('outra-barbearia');
        $profissionalOutro = Profissional::create(['tenant_id' => $outro->id, 'nome' => 'Lucas', 'ativo' => true]);
        $deOutro = ['tenant_id' => $outro->id, 'profissional_id' => $profissionalOutro->id];

        $this->agendamento('2026-12-02 10:00', [...$deOutro, 'no_show' => true, 'status' => 'concluido', 'lembrete_enviado' => true]);
        $this->cancelado('2026-12-10 10:00', canceladoEm: '2026-12-05 09:00', extra: $deOutro);
        $this->agendamento('2026-12-10 10:00', [...$deOutro, 'valor_total' => 50], criadoEm: '2026-12-06 09:00');
        // Mesmo horário do nosso lado: o cancelamento de lá não vira reaproveitamento aqui.
        $this->agendamento('2026-12-10 10:00', ['valor_total' => 60], criadoEm: '2026-12-06 09:00');

        $m = $this->service->calcular($this->tenant);

        $this->assertSame(1, $m['faltas']['base']);
        $this->assertSame(0.0, $m['faltas']['taxa']);
        $this->assertNull($m['confirmacao']['taxa']);
        $this->assertSame(0, $m['cancelamentos']['total']);
        $this->assertNull($m['receita_recuperada']['valor']);

        $deles = $this->service->calcular($outro);
        $this->assertSame(1, $deles['reaproveitados']['quantidade']);
        $this->assertSame(50.0, $deles['receita_recuperada']['valor']);
    }

    private function criarTenant(string $slug, string $timezone = self::TZ): Tenant
    {
        return Tenant::create([
            'nome' => 'Barbearia '.$slug,
            'slug' => $slug,
            'tipo_servico' => 'barbeiro',
            'timezone' => $timezone,
            'ativo' => true,
            'subscription_status' => 'active',
            'plano' => 'pro',
        ]);
    }

    /**
     * Agendamento com horário local do estabelecimento ("Y-m-d H:i"), gravado
     * como o painel e o bot gravam: `data_hora` em horário de parede e `inicio`/`fim`.
     */
    private function agendamento(string $inicioLocal, array $extra = [], ?string $criadoEm = null, string $tz = self::TZ): Agendamento
    {
        $duracao = $extra['duracao'] ?? 30;
        unset($extra['duracao']);
        $inicio = Carbon::parse($inicioLocal, $tz);

        $agendamento = Agendamento::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'profissional_id' => $this->joao->id,
            'cliente_nome' => 'Cliente',
            'cliente_telefone' => '5554999990000',
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addMinutes($duracao),
            'data_hora' => $inicio,
            'duracao_minutos' => $duracao,
            'status' => 'confirmado',
            'origem' => 'bot',
        ], $extra));

        if ($criadoEm) {
            DB::table('agendamentos')->where('id', $agendamento->id)
                ->update(['created_at' => Carbon::parse($criadoEm, $tz)]);
        }

        return $agendamento;
    }

    private function cancelado(string $inicioLocal, ?string $canceladoEm, ?string $criadoEm = null, array $extra = []): Agendamento
    {
        $agendamento = $this->agendamento($inicioLocal, [...$extra, 'status' => 'cancelado'], $criadoEm ?? '2026-11-25 09:00');
        DB::table('agendamentos')->where('id', $agendamento->id)
            ->update(['cancelado_em' => $canceladoEm ? Carbon::parse($canceladoEm, self::TZ) : null]);

        return $agendamento;
    }
}
