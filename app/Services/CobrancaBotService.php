<?php

namespace App\Services;

use App\Exceptions\AsaasApiException;
use App\Models\Agendamento;
use App\Models\CobrancaBot;
use App\Models\Tenant;
use App\Support\PlanoCatalogo;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

/**
 * Taxa por agendamento feito pelo bot: contagem do mês no fuso do
 * estabelecimento, criação da cobrança no Asaas e estimativa para o painel.
 *
 * Entram na conta só agendamentos de origem bot/WhatsApp, não cancelados,
 * criados no mês (fuso do estabelecimento) e depois do fim do teste grátis.
 */
class CobrancaBotService
{
    public const DIAS_PARA_VENCIMENTO = 5;

    public function __construct(private AsaasService $asaas) {}

    public function periodoAtual(Tenant $tenant, ?CarbonInterface $agora = null): string
    {
        return Carbon::instance($agora ?? now())->setTimezone($tenant->resolvedTimezone())->format('Y-m');
    }

    public function periodoAnterior(Tenant $tenant, ?CarbonInterface $agora = null): string
    {
        return Carbon::instance($agora ?? now())
            ->setTimezone($tenant->resolvedTimezone())
            ->startOfMonth()
            ->subMonthNoOverflow()
            ->format('Y-m');
    }

    /**
     * Início (inclusive) e fim (exclusivo) do mês no fuso do estabelecimento,
     * convertidos para o fuso da aplicação, que é o fuso gravado em created_at.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function intervalo(Tenant $tenant, string $periodo): array
    {
        $inicio = Carbon::createFromFormat('!Y-m', $periodo, $tenant->resolvedTimezone())->startOfMonth();
        $fim = $inicio->copy()->addMonthNoOverflow();
        $fusoApp = (string) config('app.timezone');

        return [$inicio->setTimezone($fusoApp), $fim->setTimezone($fusoApp)];
    }

    public function contarAgendamentos(Tenant $tenant, string $periodo): int
    {
        [$inicio, $fim] = $this->intervalo($tenant, $periodo);

        // Agendamentos feitos durante o teste grátis não pagam taxa.
        if ($tenant->trial_ends_at && $tenant->trial_ends_at->greaterThan($inicio)) {
            $inicio = $tenant->trial_ends_at->copy()->setTimezone((string) config('app.timezone'));
        }

        if ($inicio->greaterThanOrEqualTo($fim)) {
            return 0;
        }

        return Agendamento::where('tenant_id', $tenant->id)
            ->whereIn('origem', Agendamento::ORIGENS_BOT)
            ->where('status', '!=', 'cancelado')
            ->where('created_at', '>=', $inicio)
            ->where('created_at', '<', $fim)
            ->count();
    }

    public function valor(int $quantidade, float $taxa): float
    {
        return round($quantidade * $taxa, 2);
    }

    /**
     * @return array{periodo: string, quantidade: int, taxa: float, valor: float}
     */
    public function estimativaMesAtual(Tenant $tenant): array
    {
        $periodo = $this->periodoAtual($tenant);
        $taxa = $tenant->isento_cobranca ? 0.0 : (float) $tenant->taxa_agendamento_bot;
        $quantidade = $this->contarAgendamentos($tenant, $periodo);

        return [
            'periodo' => $periodo,
            'quantidade' => $quantidade,
            'taxa' => $taxa,
            'valor' => $this->valor($quantidade, $taxa),
        ];
    }

    /**
     * Cria (ou tenta de novo) a cobrança do período. Idempotente: o registro
     * único (tenant, período) é reservado antes de chamar o Asaas, e antes de
     * criar a cobrança procura no Asaas uma já criada com a mesma referência.
     */
    public function gerar(Tenant $tenant, string $periodo): ?CobrancaBot
    {
        $taxa = (float) $tenant->taxa_agendamento_bot;
        if ($taxa <= 0 || ! $tenant->asaas_customer_id) {
            return null;
        }

        $quantidade = $this->contarAgendamentos($tenant, $periodo);
        if ($quantidade === 0) {
            // Uma tentativa que falhou e agora não tem mais o que cobrar
            // (agendamentos cancelados depois) deixa de ser refeita.
            CobrancaBot::where('tenant_id', $tenant->id)
                ->where('periodo', $periodo)
                ->where('status', 'falhou')
                ->whereNull('asaas_charge_id')
                ->update(['quantidade_agendamentos' => 0, 'valor_total' => 0, 'status' => 'dispensado']);

            return null;
        }

        $valorTotal = $this->valor($quantidade, $taxa);
        $statusInicial = $this->statusSemCobranca($tenant, $valorTotal) ?? 'pendente';

        $cobranca = CobrancaBot::firstOrCreate(
            ['tenant_id' => $tenant->id, 'periodo' => $periodo],
            [
                'quantidade_agendamentos' => $quantidade,
                'valor_total' => $valorTotal,
                'asaas_charge_id' => null,
                'status' => $statusInicial,
            ],
        );

        if (! $cobranca->wasRecentlyCreated) {
            if ($cobranca->asaas_charge_id || ! in_array($cobranca->status, ['pendente', 'falhou'], true)) {
                return $cobranca;
            }

            // Nova tentativa depois de uma falha: recalcula com os dados atuais.
            $cobranca->update([
                'quantidade_agendamentos' => $quantidade,
                'valor_total' => $valorTotal,
                'status' => $statusInicial,
            ]);
        }

        if ($cobranca->status !== 'pendente') {
            Log::channel('jobs')->info('CobrancaBot: período registrado sem cobrança', [
                'tenant' => $tenant->id,
                'periodo' => $periodo,
                'quantidade' => $quantidade,
                'valor_ref' => $valorTotal,
                'status' => $cobranca->status,
            ]);

            return $cobranca;
        }

        $chargeId = null;

        try {
            $chargeId = $this->asaas->buscarCobrancaPorReferencia($tenant->asaas_customer_id, $cobranca->referenciaAsaas())
                ?? $this->asaas->criarCobrancaAvulsa(
                    $tenant->asaas_customer_id,
                    $valorTotal,
                    $this->descricao($periodo, $quantidade, $taxa),
                    now()->addDays(self::DIAS_PARA_VENCIMENTO),
                    $cobranca->referenciaAsaas(),
                );
        } catch (AsaasApiException|ConnectionException $e) {
            Log::channel('jobs')->warning('CobrancaBot: falha ao falar com o Asaas', [
                'tenant' => $tenant->id,
                'periodo' => $periodo,
                'erro' => $e->getMessage(),
            ]);
        }

        $cobranca->update([
            'asaas_charge_id' => $chargeId,
            'status' => $chargeId ? 'pendente' : 'falhou',
        ]);

        Log::channel('jobs')->info('CobrancaBot: cobrança do período', [
            'tenant' => $tenant->id,
            'periodo' => $periodo,
            'quantidade' => $quantidade,
            'valor_total' => $valorTotal,
            'charge_id' => $chargeId,
        ]);

        return $cobranca;
    }

    private function statusSemCobranca(Tenant $tenant, float $valorTotal): ?string
    {
        if ($tenant->isento_cobranca) {
            return 'isento';
        }

        if ($valorTotal < (float) config('services.asaas.valor_minimo_cobranca', 5.00)) {
            return 'dispensado';
        }

        return null;
    }

    private function descricao(string $periodo, int $quantidade, float $taxa): string
    {
        $mes = Carbon::createFromFormat('!Y-m', $periodo)->format('m/Y');

        return "Agendabot — Taxa do bot {$mes}: {$quantidade} agendamento(s) × ".PlanoCatalogo::formatarReais($taxa);
    }
}
