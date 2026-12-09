<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ClientePacote;
use App\Models\Pacote;
use App\Services\PacoteService;
use App\Support\TenantAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Venda de pacote a um cliente (na ficha do cliente). */
class ClientePacoteController extends Controller
{
    public function store(Request $request, Cliente $cliente, PacoteService $pacotes): RedirectResponse
    {
        $tenant = app('tenant');
        abort_unless($cliente->tenant_id === $tenant->id, 404);
        TenantAccess::assertCliente($cliente, $tenant);

        $dados = $request->validate([
            'pacote_id' => ['required', 'integer', Rule::exists('pacotes', 'id')->where('tenant_id', $tenant->id)->where('ativo', true)],
            'valor_pago' => ['nullable', 'numeric', 'min:0', 'max:99999'],
        ]);

        $pacote = Pacote::findOrFail($dados['pacote_id']);
        $pacotes->vender($tenant, $cliente, $pacote, isset($dados['valor_pago']) ? (float) $dados['valor_pago'] : null);

        return back()->with('success', "Pacote {$pacote->nome} registrado para {$cliente->nome}. Os próximos agendamentos de {$pacote->servico?->nome} usam o saldo.");
    }

    /** Desfaz uma venda registrada por engano (só se nenhuma sessão foi usada). */
    public function destroy(Cliente $cliente, ClientePacote $clientePacote): RedirectResponse
    {
        $tenant = app('tenant');
        abort_unless($cliente->tenant_id === $tenant->id && $clientePacote->tenant_id === $tenant->id && $clientePacote->cliente_id === $cliente->id, 404);

        if ($clientePacote->agendamentos()->where('status', '!=', 'cancelado')->exists()) {
            return back()->with('erro', 'Este pacote já tem sessões usadas e não pode ser removido.');
        }

        $clientePacote->delete();

        return back()->with('success', 'Venda do pacote removida.');
    }
}
