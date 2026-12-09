<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ClientePacote;
use App\Models\Pacote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Cadastro dos pacotes de sessões que o estabelecimento vende. */
class PacoteController extends Controller
{
    public function index(): Response
    {
        $tenant = app('tenant');

        return Inertia::render('Tenant/Pacotes/Index', [
            'pacotes' => Pacote::where('tenant_id', $tenant->id)
                ->with('servico:id,nome')
                ->orderByDesc('ativo')
                ->orderBy('nome')
                ->get()
                ->map(fn (Pacote $p) => [
                    ...$p->only(['id', 'nome', 'servico_id', 'sessoes', 'valor', 'validade_dias', 'ativo']),
                    'servico_nome' => $p->servico?->nome,
                    'vendidos' => ClientePacote::where('pacote_id', $p->id)->count(),
                ]),
            'servicos' => $tenant->servicos()->where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'valor_min']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = app('tenant');
        Pacote::create([...$this->validar($request), 'tenant_id' => $tenant->id]);

        return back()->with('success', 'Pacote criado.');
    }

    public function update(Request $request, Pacote $pacote): RedirectResponse
    {
        abort_unless($pacote->tenant_id === app('tenant')->id, 404);
        $pacote->update([...$this->validar($request), 'ativo' => $request->boolean('ativo', $pacote->ativo)]);

        return back()->with('success', 'Pacote atualizado. Vendas anteriores não mudam.');
    }

    public function destroy(Pacote $pacote): RedirectResponse
    {
        abort_unless($pacote->tenant_id === app('tenant')->id, 404);

        // Pacote já vendido só sai da vitrine: o histórico dos clientes continua.
        if (ClientePacote::where('pacote_id', $pacote->id)->exists()) {
            $pacote->update(['ativo' => false]);

            return back()->with('success', 'Pacote desativado. Quem já comprou continua com o saldo.');
        }

        $pacote->delete();

        return back()->with('success', 'Pacote excluído.');
    }

    private function validar(Request $request): array
    {
        $tenantId = app('tenant')->id;

        return $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'servico_id' => ['required', 'integer', Rule::exists('servicos', 'id')->where('tenant_id', $tenantId)],
            'sessoes' => ['required', 'integer', 'min:2', 'max:100'],
            'valor' => ['required', 'numeric', 'min:0', 'max:99999'],
            'validade_dias' => ['nullable', 'integer', 'min:7', 'max:730'],
        ], [
            'sessoes.min' => 'Um pacote tem pelo menos 2 sessões.',
        ]);
    }
}
