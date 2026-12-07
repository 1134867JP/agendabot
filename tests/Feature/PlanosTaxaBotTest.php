<?php

namespace Tests\Feature;

use App\Jobs\GerarCobrancaBotJob;
use App\Models\CobrancaBot;
use App\Models\Profissional;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CobrancaBotService;
use App\Support\PlanoCatalogo;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Planos e taxa por agendamento feito pelo bot: config/plans.php é a única
 * fonte de preço mensal e taxa, e o fluxo completo (telas, taxa do tenant,
 * cobrança mensal no Asaas e baixa pelo webhook) usa esses números.
 */
class PlanosTaxaBotTest extends TestCase
{
    use RefreshDatabase;

    private int $sequencia = 0;

    /** Um caso por plano de config/plans.php (lido do arquivo, não da lista fixa). */
    public static function planos(): array
    {
        $planos = require __DIR__.'/../../config/plans.php';

        return array_combine(array_keys($planos), array_map(fn (string $slug) => [$slug], array_keys($planos)));
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.asaas.webhook_secret' => 'segredo', 'services.asaas.valor_minimo_cobranca' => 5.00]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_catalogo_cobre_os_planos_com_taxa_positiva(): void
    {
        $this->assertNotEmpty(PlanoCatalogo::slugs());

        foreach (PlanoCatalogo::slugs() as $slug) {
            $this->assertGreaterThan(0, PlanoCatalogo::valorMensal($slug), $slug);
            $this->assertGreaterThan(0, PlanoCatalogo::taxaAgendamentoBot($slug), $slug);
        }
    }

    #[DataProvider('planos')]
    public function test_pagina_de_precos_mostra_os_numeros_da_config(string $plano): void
    {
        $valor = (float) config("plans.{$plano}.valor");
        $taxa = (float) config("plans.{$plano}.taxa_agendamento_bot");

        $this->get(route('precos'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Precos')
                ->where("planos.{$plano}.valor", $this->igual($valor))
                ->where("planos.{$plano}.valor_anual", $this->igual(round($valor * PlanoCatalogo::MESES_PAGOS_NO_ANUAL, 2)))
                ->where("planos.{$plano}.taxa_agendamento_bot", $this->igual($taxa))
                ->where("planos.{$plano}.limite_bot_mes", config("plans.{$plano}.limite_bot_mes"))
                ->where("planos.{$plano}.features", fn ($features) => collect($features)
                    ->every(fn (string $f) => ! str_contains($f, 'R$')))
                ->where('trialDias', PlanoCatalogo::diasTrial())
                ->where('mesesPagosNoAnual', PlanoCatalogo::MESES_PAGOS_NO_ANUAL)
            );
    }

    #[DataProvider('planos')]
    public function test_onboarding_mostra_e_aplica_a_taxa_do_plano(string $plano): void
    {
        [$tenant, $user] = $this->tenantComDono(['subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(10)]);

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenant->id])
            ->get(route('onboarding.step2'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Step2')
                ->where("planos.{$plano}.valor", $this->igual((float) config("plans.{$plano}.valor")))
                ->where("planos.{$plano}.taxa_agendamento_bot", $this->igual((float) config("plans.{$plano}.taxa_agendamento_bot")))
            );

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenant->id])
            ->post(route('onboarding.checkout'), ['plano' => $plano])
            ->assertRedirect(route('onboarding.step3'));

        $tenant->refresh();
        $this->assertSame($plano, $tenant->plano);
        $this->assertSame((float) config("plans.{$plano}.taxa_agendamento_bot"), (float) $tenant->taxa_agendamento_bot);
    }

    public function test_tenant_novo_nasce_no_plano_padrao_com_a_taxa_dele(): void
    {
        $tenant = Tenant::create(['nome' => 'Sem plano', 'slug' => 'sem-plano', 'tipo_servico' => 'barbeiro']);

        $this->assertSame(PlanoCatalogo::PADRAO, $tenant->plano);
        $this->assertSame(PlanoCatalogo::taxaAgendamentoBot(PlanoCatalogo::PADRAO), (float) $tenant->taxa_agendamento_bot);
    }

    #[DataProvider('planos')]
    public function test_assinar_pelo_webhook_aplica_plano_e_taxa(string $plano): void
    {
        [$tenant] = $this->tenantComDono([
            'subscription_status' => 'trial',
            'taxa_agendamento_bot' => 0,
            'asaas_customer_id' => 'cus_assina',
        ]);

        $this->webhook('PAYMENT_RECEIVED', [
            'id' => 'pay_assina',
            'customer' => 'cus_assina',
            'value' => PlanoCatalogo::valorMensal($plano),
            'externalReference' => "assinatura_tenant_{$tenant->id}_{$plano}_mensal",
        ])->assertOk();

        $tenant->refresh();
        $this->assertSame('active', $tenant->subscription_status);
        $this->assertSame($plano, $tenant->plano);
        $this->assertSame(PlanoCatalogo::taxaAgendamentoBot($plano), (float) $tenant->taxa_agendamento_bot);
    }

    #[DataProvider('planos')]
    public function test_trocar_de_plano_na_renovacao_aplica_a_taxa_e_o_valor_do_novo_plano(string $plano): void
    {
        $outro = collect(PlanoCatalogo::slugs())->first(fn (string $slug) => $slug !== $plano);
        [$tenant, $user] = $this->tenantComDono([
            'plano' => $outro,
            'taxa_agendamento_bot' => PlanoCatalogo::taxaAgendamentoBot($outro),
            'subscription_status' => 'active',
            'asaas_customer_id' => 'cus_troca',
        ]);
        Http::fake([
            '*/payments' => Http::response(['id' => 'pay_troca', 'invoiceUrl' => 'https://asaas.test/pix/troca'], 200),
        ]);

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenant->id])
            ->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->post(route('tenant.renovar.store'), ['plano' => $plano, 'ciclo' => 'mensal', 'metodo' => 'PIX'])
            ->assertStatus(409);

        $tenant->refresh();
        $this->assertSame($plano, $tenant->plano);
        $this->assertSame(PlanoCatalogo::taxaAgendamentoBot($plano), (float) $tenant->taxa_agendamento_bot);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/payments')
            && (float) $request['value'] === PlanoCatalogo::valorMensal($plano));
    }

    public function test_renovar_o_mesmo_plano_mantem_a_taxa_contratada(): void
    {
        [$tenant] = $this->tenantComDono([
            'plano' => 'pro',
            'taxa_agendamento_bot' => 0,
            'subscription_status' => 'active',
            'asaas_customer_id' => 'cus_renova',
        ]);

        $this->webhook('PAYMENT_RECEIVED', [
            'id' => 'pay_renova',
            'customer' => 'cus_renova',
            'value' => PlanoCatalogo::valorMensal('pro'),
            'externalReference' => "assinatura_tenant_{$tenant->id}_pro_mensal",
        ])->assertOk();

        $this->assertSame(0.0, (float) $tenant->fresh()->taxa_agendamento_bot);
    }

    #[DataProvider('planos')]
    public function test_cobranca_mensal_conta_so_agendamentos_do_bot_do_mes_no_fuso_do_tenant(string $plano): void
    {
        // 1º/12 às 08:00 em São Paulo (fuso da aplicação); o tenant está no Acre (UTC-5).
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00', 'America/Sao_Paulo'));
        $taxa = PlanoCatalogo::taxaAgendamentoBot($plano);
        $quantidadeBot = (int) ceil(10 / $taxa); // garante valor acima do mínimo do Asaas

        [$tenant] = $this->tenantComDono([
            'plano' => $plano,
            'taxa_agendamento_bot' => $taxa,
            'subscription_status' => 'active',
            'asaas_customer_id' => 'cus_mensal',
            'timezone' => 'America/Rio_Branco',
            'trial_ends_at' => Carbon::parse('2026-09-01'),
        ]);
        [$outro] = $this->tenantComDono(['plano' => $plano, 'subscription_status' => 'active']);

        // Contam: bot e "whatsapp" (origem legada) de novembro no horário do Acre.
        $this->agendamentos($tenant, $quantidadeBot - 2, 'bot', '2026-11-15 10:00', 'America/Rio_Branco');
        $this->agendamentos($tenant, 1, 'whatsapp', '2026-11-20 10:00', 'America/Rio_Branco');
        $this->agendamentos($tenant, 1, 'bot', '2026-11-01 00:30', 'America/Rio_Branco');
        // Não contam: manual, cancelado, outubro no fuso do tenant (mas já
        // novembro em São Paulo), dezembro no fuso do tenant e outro tenant.
        $this->agendamentos($tenant, 3, 'manual', '2026-11-10 10:00', 'America/Rio_Branco');
        $this->agendamentos($tenant, 2, 'bot', '2026-11-11 10:00', 'America/Rio_Branco', 'cancelado');
        $this->agendamentos($tenant, 1, 'bot', '2026-10-31 23:30', 'America/Rio_Branco');
        $this->agendamentos($tenant, 1, 'bot', '2026-12-01 00:10', 'America/Rio_Branco');
        $this->agendamentos($outro, 4, 'bot', '2026-11-12 10:00', 'America/Rio_Branco');

        Http::fake([
            '*/payments?*' => Http::response(['data' => []], 200),
            '*/payments' => Http::response(['id' => 'pay_taxa_nov'], 200),
        ]);

        (new GerarCobrancaBotJob)->handle(app(CobrancaBotService::class));

        $cobranca = CobrancaBot::where('tenant_id', $tenant->id)->sole();
        $valorEsperado = round($quantidadeBot * $taxa, 2);
        $this->assertSame('2026-11', $cobranca->periodo);
        $this->assertSame($quantidadeBot, $cobranca->quantidade_agendamentos);
        $this->assertSame($valorEsperado, (float) $cobranca->valor_total);
        $this->assertSame('pendente', $cobranca->status);
        $this->assertSame('pay_taxa_nov', $cobranca->asaas_charge_id);
        $this->assertSame(0, CobrancaBot::where('tenant_id', $outro->id)->count());

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/payments')
            && $request['customer'] === 'cus_mensal'
            && (float) $request['value'] === $valorEsperado
            && $request['externalReference'] === "cobranca_bot_{$cobranca->id}");

        // Rodar de novo não cria outra cobrança.
        (new GerarCobrancaBotJob)->handle(app(CobrancaBotService::class));
        $this->assertSame(1, CobrancaBot::where('tenant_id', $tenant->id)->count());
        Http::assertSentCount(2);
    }

    #[DataProvider('planos')]
    public function test_webhook_da_taxa_marca_paga_e_vencida_sem_mexer_na_assinatura(string $plano): void
    {
        [$tenant] = $this->tenantComDono([
            'plano' => $plano,
            'taxa_agendamento_bot' => PlanoCatalogo::taxaAgendamentoBot($plano),
            'subscription_status' => 'active',
            'subscription_ends_at' => now()->addDays(20),
            'asaas_customer_id' => 'cus_webhook_taxa',
        ]);
        $fimAssinatura = $tenant->subscription_ends_at->toIso8601String();
        $vencida = $this->cobranca($tenant, '2026-10', 'pay_out');
        $paga = $this->cobranca($tenant, '2026-11', 'pay_nov');

        $this->webhook('PAYMENT_OVERDUE', $this->pagamento($vencida))->assertOk();
        $this->webhook('PAYMENT_RECEIVED', $this->pagamento($paga))->assertOk();
        // Um "vencido" que chega depois não desfaz o pagamento.
        $this->webhook('PAYMENT_OVERDUE', $this->pagamento($paga), 'evt_atrasado')->assertOk();

        $this->assertSame('vencido', $vencida->fresh()->status);
        $this->assertSame('pago', $paga->fresh()->status);

        $tenant->refresh();
        $this->assertSame('active', $tenant->subscription_status);
        $this->assertSame($plano, $tenant->plano);
        $this->assertSame($fimAssinatura, $tenant->subscription_ends_at->toIso8601String());
        $this->assertDatabaseCount('subscription_events', 0);
    }

    public function test_webhook_da_taxa_ignora_cobranca_de_outro_cliente_ou_id_diferente(): void
    {
        [$tenant] = $this->tenantComDono(['subscription_status' => 'active', 'asaas_customer_id' => 'cus_dono']);
        [$intruso] = $this->tenantComDono(['subscription_status' => 'past_due', 'asaas_customer_id' => 'cus_intruso']);
        $cobranca = $this->cobranca($tenant, '2026-11', 'pay_certo');

        $this->webhook('PAYMENT_RECEIVED', ['id' => 'pay_certo', 'customer' => 'cus_intruso', 'value' => 10,
            'externalReference' => "cobranca_bot_{$cobranca->id}"])->assertOk();
        $this->webhook('PAYMENT_RECEIVED', ['id' => 'pay_errado', 'customer' => 'cus_dono', 'value' => 10,
            'externalReference' => "cobranca_bot_{$cobranca->id}"], 'evt_2')->assertOk();

        $this->assertSame('pendente', $cobranca->fresh()->status);
        $this->assertSame('past_due', $intruso->fresh()->subscription_status);
    }

    public function test_agendamentos_do_teste_gratis_nao_pagam_taxa(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00', 'America/Sao_Paulo'));
        [$tenant] = $this->tenantComDono([
            'plano' => 'starter',
            'taxa_agendamento_bot' => 0.40,
            'subscription_status' => 'active',
            'asaas_customer_id' => 'cus_trial',
            'trial_ends_at' => Carbon::parse('2026-11-20 00:00', 'America/Sao_Paulo'),
        ]);
        $this->agendamentos($tenant, 30, 'bot', '2026-11-10 10:00', 'America/Sao_Paulo');
        $this->agendamentos($tenant, 20, 'bot', '2026-11-25 10:00', 'America/Sao_Paulo');
        Http::fake([
            '*/payments?*' => Http::response(['data' => []], 200),
            '*/payments' => Http::response(['id' => 'pay_pos_trial'], 200),
        ]);

        (new GerarCobrancaBotJob)->handle(app(CobrancaBotService::class));

        $cobranca = CobrancaBot::where('tenant_id', $tenant->id)->sole();
        $this->assertSame(20, $cobranca->quantidade_agendamentos);
        $this->assertSame(8.0, (float) $cobranca->valor_total);
    }

    public function test_valor_abaixo_do_minimo_e_isento_nao_geram_cobranca_no_asaas(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00', 'America/Sao_Paulo'));
        [$pouco] = $this->tenantComDono(['plano' => 'starter', 'taxa_agendamento_bot' => 0.40,
            'subscription_status' => 'active', 'asaas_customer_id' => 'cus_pouco', 'trial_ends_at' => null]);
        [$isento] = $this->tenantComDono(['plano' => 'pro', 'taxa_agendamento_bot' => 0.30, 'isento_cobranca' => true,
            'subscription_status' => 'active', 'asaas_customer_id' => 'cus_isento', 'trial_ends_at' => null]);
        $this->agendamentos($pouco, 3, 'bot', '2026-11-10 10:00', 'America/Sao_Paulo');
        $this->agendamentos($isento, 50, 'bot', '2026-11-10 10:00', 'America/Sao_Paulo');
        Http::fake();

        (new GerarCobrancaBotJob)->handle(app(CobrancaBotService::class));

        $this->assertSame('dispensado', CobrancaBot::where('tenant_id', $pouco->id)->sole()->status);
        $this->assertSame('isento', CobrancaBot::where('tenant_id', $isento->id)->sole()->status);
        Http::assertNothingSent();
    }

    public function test_falha_no_asaas_marca_falhou_e_nova_tentativa_reaproveita_cobranca_existente(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00', 'America/Sao_Paulo'));
        [$tenant] = $this->tenantComDono(['plano' => 'starter', 'taxa_agendamento_bot' => 0.40,
            'subscription_status' => 'active', 'asaas_customer_id' => 'cus_falha', 'trial_ends_at' => null]);
        $this->agendamentos($tenant, 20, 'bot', '2026-11-10 10:00', 'America/Sao_Paulo');

        // 1ª rodada: Asaas fora do ar. 2ª rodada: a cobrança já existe lá
        // (criada apesar do erro) e deve ser reaproveitada, sem duplicar.
        $asaasNoAr = false;
        Http::fake(function (Request $request) use (&$asaasNoAr) {
            if ($request->method() === 'GET') {
                return Http::response(['data' => $asaasNoAr ? [['id' => 'pay_ja_existe']] : []], 200);
            }

            return $asaasNoAr
                ? Http::response(['id' => 'pay_duplicada'], 200)
                : Http::response(['errors' => [['description' => 'indisponível']]], 500);
        });

        try {
            (new GerarCobrancaBotJob)->handle(app(CobrancaBotService::class));
            $this->fail('O job deveria lançar exceção para a fila tentar de novo.');
        } catch (RuntimeException) {
        }

        $cobranca = CobrancaBot::where('tenant_id', $tenant->id)->sole();
        $this->assertSame('falhou', $cobranca->status);
        $this->assertNull($cobranca->asaas_charge_id);

        $asaasNoAr = true;
        (new GerarCobrancaBotJob)->handle(app(CobrancaBotService::class));

        $cobranca->refresh();
        $this->assertSame('pendente', $cobranca->status);
        $this->assertSame('pay_ja_existe', $cobranca->asaas_charge_id);
        Http::assertSentCount(3); // GET + POST (falha) + GET (encontra), sem segundo POST
    }

    public function test_dashboard_mostra_estimativa_so_para_o_dono(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
        [$tenant, $dono] = $this->tenantComDono(['plano' => 'pro', 'taxa_agendamento_bot' => 0.30,
            'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(10), 'trial_ends_at' => null]);
        $this->agendamentos($tenant, 4, 'bot', '2026-12-10 10:00', 'America/Sao_Paulo');
        $this->agendamentos($tenant, 2, 'manual', '2026-12-10 10:00', 'America/Sao_Paulo');

        $this->actingAs($dono)
            ->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.bot_taxa', $this->igual(0.3))
                ->where('stats.bot_estimativa_agendamentos', 4)
                ->where('stats.bot_estimativa', $this->igual(1.2))
            );

        $funcionario = User::factory()->create();
        $tenant->users()->attach($funcionario->id, ['papel' => 'profissional', 'ativo' => true]);
        Profissional::create(['tenant_id' => $tenant->id, 'user_id' => $funcionario->id, 'nome' => 'João', 'ativo' => true]);

        $this->actingAs($funcionario)
            ->withSession(['tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.bot_taxa', $this->igual(0.0))
                ->where('ultima_cobranca_bot', null)
            );
    }

    /** Compara números vindos do JSON do Inertia (499.0 chega como 499). */
    private function igual(float $esperado): \Closure
    {
        return fn ($valor) => is_numeric($valor) && abs((float) $valor - $esperado) < 0.001;
    }

    private function tenantComDono(array $atributos = []): array
    {
        $this->sequencia++;
        $tenant = Tenant::create(array_merge([
            'nome' => "Barbearia {$this->sequencia}",
            'slug' => "barbearia-taxa-{$this->sequencia}",
            'tipo_servico' => 'barbeiro',
            'ativo' => true,
        ], $atributos));
        $user = User::factory()->create();
        $tenant->users()->attach($user->id, ['papel' => 'admin', 'ativo' => true]);

        return [$tenant, $user];
    }

    private function agendamentos(Tenant $tenant, int $quantidade, string $origem, string $criadoEm, string $fuso, string $status = 'confirmado'): void
    {
        $criado = Carbon::parse($criadoEm, $fuso)->setTimezone((string) config('app.timezone'));

        for ($i = 0; $i < $quantidade; $i++) {
            $this->sequencia++;
            $inicio = Carbon::parse('2027-01-01 08:00', 'UTC')->addMinutes(30 * $this->sequencia);
            DB::table('agendamentos')->insert([
                'tenant_id' => $tenant->id,
                'cliente_nome' => "Cliente {$this->sequencia}",
                'cliente_telefone' => '55119'.str_pad((string) $this->sequencia, 8, '0', STR_PAD_LEFT),
                'inicio' => $inicio,
                'fim' => $inicio->copy()->addMinutes(30),
                'status' => $status,
                'origem' => $origem,
                'created_at' => $criado->format('Y-m-d H:i:s'),
                'updated_at' => $criado->format('Y-m-d H:i:s'),
            ]);
        }
    }

    private function cobranca(Tenant $tenant, string $periodo, string $chargeId): CobrancaBot
    {
        return CobrancaBot::create([
            'tenant_id' => $tenant->id,
            'periodo' => $periodo,
            'quantidade_agendamentos' => 30,
            'valor_total' => 12,
            'asaas_charge_id' => $chargeId,
            'status' => 'pendente',
        ]);
    }

    private function pagamento(CobrancaBot $cobranca): array
    {
        return [
            'id' => $cobranca->asaas_charge_id,
            'customer' => $cobranca->tenant->asaas_customer_id,
            'value' => (float) $cobranca->valor_total,
            'externalReference' => $cobranca->referenciaAsaas(),
        ];
    }

    private function webhook(string $evento, array $pagamento, ?string $eventId = null)
    {
        return $this->postJson(route('asaas.webhook'), [
            'id' => $eventId ?? 'evt_'.$evento.'_'.$pagamento['id'],
            'event' => $evento,
            'payment' => $pagamento,
        ], ['asaas-access-token' => 'segredo']);
    }
}
