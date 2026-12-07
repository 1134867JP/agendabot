<?php

namespace App\Http\Controllers;

use App\Mail\AssinaturaPendenteMail;
use App\Models\Agendamento;
use App\Models\CobrancaBot;
use App\Models\Tenant;
use App\Support\PlanoCatalogo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AsaasWebhookController extends Controller
{
    public function handle(Request $request): Response
    {
        $secret = (string) config('services.asaas.webhook_secret', '');
        $token = (string) $request->header('asaas-access-token', '');
        if ($secret === '' || ! hash_equals($secret, $token)) {
            return response('Unauthorized', 401);
        }

        $event = $request->input('event');
        $payment = $request->input('payment', []);

        $externalReference = (string) data_get($payment, 'externalReference', '');
        if (preg_match('/^deposit_agendamento_(\d+)$/', $externalReference, $matches)) {
            $paymentId = (string) data_get($payment, 'id', '');
            $agendamento = Agendamento::whereKey((int) $matches[1])
                ->where('deposit_payment_id', $paymentId)
                ->first();

            if (! $agendamento) {
                return response('ok');
            }

            $valorRecebido = (float) data_get($payment, 'value', 0);
            $valorEsperado = (float) ($agendamento->deposit_amount ?? 0);

            if ($valorEsperado > 0 && abs($valorRecebido - $valorEsperado) > 0.01) {
                Log::warning('ASAAS_DEPOSIT_AMOUNT_MISMATCH', [
                    'agendamento_id' => $agendamento->id,
                    'payment_id' => $paymentId,
                ]);

                return response('ok');
            }

            if (in_array($event, ['PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED'], true)) {
                $agendamento->update([
                    'deposit_status' => 'paid',
                    'deposit_payment_id' => $paymentId,
                ]);
            }

            return response('ok');
        }

        // Taxa mensal do bot: atualiza só a CobrancaBot, nunca a assinatura
        // (pagar a taxa não renova o plano; atrasar a taxa não suspende a conta).
        $cobrancaBot = $this->cobrancaBotDoPagamento($payment, $externalReference);
        if ($cobrancaBot !== false) {
            if ($cobrancaBot !== null) {
                $this->atualizarCobrancaBot($cobrancaBot, (string) $event);
            }

            return response('ok');
        }

        $customerId = data_get($payment, 'customer');
        $tenant = Tenant::where('asaas_customer_id', $customerId)->first();

        if (! $tenant) {
            return response('ok');
        }

        // O Asaas pode reenviar o mesmo webhook. O ID oficial é preferido; para
        // payloads antigos/sem ID, o hash do corpo mantém o processamento idempotente.
        $eventId = (string) $request->input('id', '');
        if ($eventId === '') {
            $eventId = 'sha256:'.hash('sha256', $request->getContent());
        }

        $plano = null;
        $ciclo = 'mensal';
        $planos = implode('|', array_map(fn (string $slug) => preg_quote($slug, '/'), PlanoCatalogo::slugs()));
        if (preg_match('/^assinatura_tenant_'.preg_quote((string) $tenant->id, '/').'_('.$planos.')_(mensal|anual)$/', $externalReference, $matches)) {
            $plano = $matches[1];
            $ciclo = $matches[2];
        }

        DB::transaction(function () use ($tenant, $event, $eventId, $payment, $request, $plano, $ciclo): void {
            $inserido = DB::table('subscription_events')->insertOrIgnore([
                'tenant_id' => $tenant->id,
                'event_id' => $eventId,
                'tipo' => $event,
                'asaas_payment_id' => data_get($payment, 'id'),
                'valor' => data_get($payment, 'value'),
                'payload' => json_encode($request->all(), JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserido === 0) {
                return;
            }

            match ($event) {
                'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED' => $this->ativar($tenant, $plano, $ciclo),
                'PAYMENT_OVERDUE' => $this->marcarVencido($tenant),
                'SUBSCRIPTION_DELETED' => $this->cancelar($tenant),
                default => null,
            };
        });

        return response('ok');
    }

    private function ativar(Tenant $tenant, ?string $plano = null, string $ciclo = 'mensal'): void
    {
        $dados = [
            'subscription_status' => 'active',
            'subscription_ends_at' => $ciclo === 'anual' ? now()->addYear() : now()->addMonth(),
        ];

        // Ao assinar (vindo do teste/cancelamento) ou trocar de plano, o
        // estabelecimento passa a pagar a taxa vigente do plano. Renovações do
        // mesmo plano mantêm a taxa contratada.
        $assinando = ! in_array($tenant->subscription_status, ['active', 'past_due'], true);
        if ($plano !== null && ($assinando || $plano !== $tenant->plano)) {
            $dados = array_merge($dados, PlanoCatalogo::atributosDoPlano($plano));
        }

        $tenant->update($dados);
    }

    /**
     * CobrancaBot a que o pagamento se refere; null se é uma cobrança da taxa
     * que não reconhecemos (ignorada); false se não é cobrança da taxa.
     */
    private function cobrancaBotDoPagamento(array $payment, string $externalReference): CobrancaBot|false|null
    {
        $paymentId = (string) data_get($payment, 'id', '');

        if (preg_match('/^'.CobrancaBot::PREFIXO_REFERENCIA.'(\d+)$/', $externalReference, $matches)) {
            return CobrancaBot::whereKey((int) $matches[1])
                ->where('asaas_charge_id', $paymentId)
                ->whereHas('tenant', fn ($q) => $q->where('asaas_customer_id', (string) data_get($payment, 'customer', '')))
                ->first();
        }

        // Cobranças da taxa criadas antes da referência cobranca_bot_{id}.
        if (str_starts_with($externalReference, 'taxa_bot_')) {
            return $paymentId !== ''
                ? CobrancaBot::where('asaas_charge_id', $paymentId)->first()
                : null;
        }

        return false;
    }

    private function atualizarCobrancaBot(CobrancaBot $cobranca, string $event): void
    {
        $status = match ($event) {
            'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED' => 'pago',
            'PAYMENT_OVERDUE' => 'vencido',
            default => null,
        };

        // Um "vencido" atrasado não desfaz um pagamento já confirmado.
        if ($status === null || ($status === 'vencido' && $cobranca->status === 'pago')) {
            return;
        }

        $cobranca->update(['status' => $status]);
    }

    private function marcarVencido(Tenant $tenant): void
    {
        $tenant->update([
            'subscription_status' => 'past_due',
            'subscription_ends_at' => now(),
        ]);

        $dono = $tenant->users()->first();
        if ($dono) {
            Mail::to($dono->email)->queue(new AssinaturaPendenteMail($tenant));
        }
    }

    private function cancelar(Tenant $tenant): void
    {
        $tenant->update(['subscription_status' => 'canceled']);
    }
}
