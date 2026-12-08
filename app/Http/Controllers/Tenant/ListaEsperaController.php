<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ListaEspera;
use App\Services\ListaEsperaService;
use App\Support\Telefone;
use App\Support\TelefoneBr;
use App\Support\TenantAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ListaEsperaController extends Controller
{
    public function index(): Response
    {
        $tenant = app('tenant');
        $this->apenasEquipeDoBalcao($tenant);

        $entradas = ListaEspera::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('status', [ListaEspera::STATUS_AGUARDANDO, ListaEspera::STATUS_OFERECIDO])
            ->with(['servico:id,nome', 'profissional:id,nome'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (ListaEspera $e) => $this->resumo($e));

        // Quem foi atendido pela lista nos últimos dias (mostra que a função funciona).
        $atendidos = ListaEspera::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', ListaEspera::STATUS_ATENDIDO)
            ->where('updated_at', '>=', now()->subDays(14))
            ->with(['servico:id,nome', 'profissional:id,nome'])
            ->latest('updated_at')
            ->limit(10)
            ->get()
            ->map(fn (ListaEspera $e) => [
                'id' => $e->id,
                'cliente_nome' => $e->cliente_nome,
                'cliente_telefone' => $e->cliente_telefone,
                'servico' => $e->servico?->nome,
                'profissional' => $e->profissional?->nome,
                'atendido_em' => $e->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('Tenant/ListaEspera/Index', [
            'entradas' => $entradas,
            'atendidos' => $atendidos,
            'profissionais' => $tenant->profissionais()->where('ativo', true)->orderBy('nome')->get(['id', 'nome']),
            'servicos' => $tenant->servicos()->where('ativo', true)->orderBy('nome')->get(['id', 'nome']),
            'minutosOferta' => $tenant->minutosOfertaListaEspera(),
            'whatsappConectado' => (bool) $tenant->whatsapp_conectado,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = app('tenant');
        $this->apenasEquipeDoBalcao($tenant);

        $request->merge(['cliente_telefone' => TelefoneBr::normalizar((string) $request->input('cliente_telefone'))]);

        $data = $request->validate([
            'cliente_nome' => ['required', 'string', 'max:255'],
            'cliente_telefone' => ['required', 'string', 'max:40', fn ($attr, $valor, $fail) => TelefoneBr::valido($valor)
                ? null
                : $fail('Informe um telefone válido com DDD, por exemplo: (54) 99999-1234.')],
            'profissional_id' => ['nullable', Rule::exists('profissionais', 'id')->where('tenant_id', $tenant->id)],
            'servico_id' => ['nullable', Rule::exists('servicos', 'id')->where('tenant_id', $tenant->id)],
            'data_inicial' => ['nullable', 'date', 'after_or_equal:today'],
            'data_final' => ['nullable', 'date', 'after_or_equal:data_inicial', 'after_or_equal:today'],
            'hora_inicio' => ['nullable', 'date_format:H:i'],
            'hora_fim' => ['nullable', 'date_format:H:i', 'after:hora_inicio'],
        ]);

        // Um dia só: basta informar a data inicial.
        if (! empty($data['data_inicial']) && empty($data['data_final'])) {
            $data['data_final'] = $data['data_inicial'];
        }

        // A mesma pessoa não entra duas vezes para o mesmo pedido.
        $jaNaFila = ListaEspera::where('tenant_id', $tenant->id)
            ->whereIn('status', [ListaEspera::STATUS_AGUARDANDO, ListaEspera::STATUS_OFERECIDO])
            ->whereIn('cliente_telefone', Telefone::variantes($data['cliente_telefone']))
            ->where('servico_id', $data['servico_id'] ?? null)
            ->where('profissional_id', $data['profissional_id'] ?? null)
            ->where('data_inicial', $data['data_inicial'] ?? null)
            ->where('data_final', $data['data_final'] ?? null)
            ->where('hora_inicio', $data['hora_inicio'] ?? null)
            ->where('hora_fim', $data['hora_fim'] ?? null)
            ->exists();
        if ($jaNaFila) {
            return back()->withErrors(['cliente_telefone' => 'Essa pessoa já está na lista de espera com esse mesmo pedido.']);
        }

        ListaEspera::create([
            ...$data,
            'tenant_id' => $tenant->id,
            'cliente_id' => Cliente::where('tenant_id', $tenant->id)
                ->whereIn('telefone', Telefone::variantes($data['cliente_telefone']))
                ->value('id'),
            'status' => ListaEspera::STATUS_AGUARDANDO,
        ]);

        return back()->with('success', 'Cliente adicionado à lista de espera.');
    }

    public function destroy(ListaEspera $listaEspera, ListaEsperaService $servico): RedirectResponse
    {
        $tenant = app('tenant');
        $this->apenasEquipeDoBalcao($tenant);
        abort_unless($listaEspera->tenant_id === $tenant->id, 403);

        if (in_array($listaEspera->status, [ListaEspera::STATUS_AGUARDANDO, ListaEspera::STATUS_OFERECIDO], true)) {
            $servico->remover($listaEspera);
        }

        return back()->with('success', 'Pessoa removida da lista de espera.');
    }

    /** Quem atende só a própria agenda (papel profissional) não vê telefones de outros clientes. */
    private function apenasEquipeDoBalcao($tenant): void
    {
        abort_if(TenantAccess::profissionalId($tenant) !== null, 403);
    }

    private function resumo(ListaEspera $e): array
    {
        $oferta = $e->status === ListaEspera::STATUS_OFERECIDO
            ? $e->ofertas()->where('status', 'pendente')->latest('id')->first()
            : null;

        return [
            'id' => $e->id,
            'cliente_nome' => $e->cliente_nome,
            'cliente_telefone' => $e->cliente_telefone,
            'status' => $e->status,
            'servico' => $e->servico?->nome,
            'profissional' => $e->profissional?->nome,
            'periodo' => $e->periodoTexto(),
            'faixa' => $e->faixaTexto(),
            'entrou_em' => $e->created_at?->toIso8601String(),
            'oferta_expira_em' => $oferta?->expira_em?->toIso8601String(),
        ];
    }
}
