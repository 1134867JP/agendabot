<?php

namespace App\Services;

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\ClientePacote;
use App\Models\Pacote;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Pacotes de sessões: venda ao cliente e uso automático do saldo quando ele
 * agenda o serviço do pacote (pelo painel, bot, página pública ou horário fixo).
 */
class PacoteService
{
    public function vender(Tenant $tenant, Cliente $cliente, Pacote $pacote, ?float $valorPago = null, ?Carbon $compradoEm = null): ClientePacote
    {
        abort_unless($cliente->tenant_id === $tenant->id && $pacote->tenant_id === $tenant->id, 404);
        $compradoEm ??= Carbon::now($tenant->resolvedTimezone());

        return ClientePacote::create([
            'tenant_id' => $tenant->id,
            'cliente_id' => $cliente->id,
            'pacote_id' => $pacote->id,
            'servico_id' => $pacote->servico_id,
            'nome' => $pacote->nome,
            'sessoes_total' => $pacote->sessoes,
            'valor_pago' => $valorPago ?? $pacote->valor,
            'comprado_em' => $compradoEm->toDateString(),
            'expira_em' => $pacote->validade_dias ? $compradoEm->copy()->addDays($pacote->validade_dias)->toDateString() : null,
        ]);
    }

    /**
     * Usa uma sessão de um pacote do cliente, se houver saldo para um dos
     * serviços do agendamento. Chamado dentro da transação que cria o
     * agendamento: a trava na linha do pacote impede usar a mesma sessão duas vezes.
     */
    public function usarSessaoSeHouver(Agendamento $agendamento): ?ClientePacote
    {
        if (! $agendamento->cliente_id || $agendamento->cliente_pacote_id) {
            return null;
        }

        $itens = $agendamento->itensServico()->get();
        $servicoIds = $itens->pluck('servico_id')->filter()->push($agendamento->servico_id)->filter()->unique()->values();
        if ($servicoIds->isEmpty()) {
            return null;
        }

        $quando = ($agendamento->data_hora ?? $agendamento->inicio)?->copy()->setTimezone($agendamento->tenant->resolvedTimezone()) ?? now();

        $candidatos = ClientePacote::where('tenant_id', $agendamento->tenant_id)
            ->where('cliente_id', $agendamento->cliente_id)
            ->whereIn('servico_id', $servicoIds)
            ->orderByRaw('expira_em IS NULL, expira_em')   // o que vence primeiro é usado primeiro
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($candidatos as $pacote) {
            if (! $pacote->valeEm($quando) || $pacote->saldo() <= 0) {
                continue;
            }

            $item = $itens->firstWhere('servico_id', $pacote->servico_id);
            $valorItem = $item?->valor !== null ? (float) $item->valor : null;
            $valorTotal = $agendamento->valor_total !== null ? (float) $agendamento->valor_total : null;
            // O serviço do pacote passa a valer a parte proporcional do pacote; os demais do combo seguem iguais.
            $novoTotal = match (true) {
                $itens->count() <= 1 => $pacote->valorPorSessao(),
                $valorTotal !== null && $valorItem !== null => round($valorTotal - $valorItem + $pacote->valorPorSessao(), 2),
                default => $valorTotal,
            };

            $agendamento->update(['cliente_pacote_id' => $pacote->id, 'valor_total' => $novoTotal]);

            return $pacote;
        }

        return null;
    }

    /**
     * Pacotes do cliente com uso e saldo, mais recentes primeiro.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function doCliente(Cliente $cliente): Collection
    {
        $hoje = Carbon::now($cliente->tenant->resolvedTimezone());

        return ClientePacote::where('tenant_id', $cliente->tenant_id)
            ->where('cliente_id', $cliente->id)
            ->comUso()
            ->orderByDesc('comprado_em')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ClientePacote $p) => [
                'id' => $p->id,
                'nome' => $p->nome,
                'sessoes_total' => $p->sessoes_total,
                'sessoes_usadas' => (int) $p->sessoes_usadas,
                'saldo' => max(0, $p->sessoes_total - (int) $p->sessoes_usadas),
                'valor_pago' => $p->valor_pago,
                'comprado_em' => $p->comprado_em->toDateString(),
                'expira_em' => $p->expira_em?->toDateString(),
                'vencido' => ! $p->valeEm($hoje),
            ]);
    }
}
