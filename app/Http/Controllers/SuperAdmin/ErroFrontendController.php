<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\ErroFrontend;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Erros de JavaScript dos usuários, agrupados, para o super admin. */
class ErroFrontendController extends Controller
{
    public function index(Request $request): Response
    {
        $situacao = $request->query('situacao') === 'resolvidos' ? 'resolvidos' : 'abertos';

        $erros = ErroFrontend::query()
            ->with('tenant:id,nome')
            ->when($situacao === 'abertos', fn ($q) => $q->whereNull('resolvido_em'))
            ->when($situacao === 'resolvidos', fn ($q) => $q->whereNotNull('resolvido_em'))
            ->orderByDesc('ultima_em')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (ErroFrontend $e) => [
                'id' => $e->id,
                'origem' => $e->origem,
                'mensagem' => $e->mensagem,
                'stack' => $e->stack,
                'componente_stack' => $e->componente_stack,
                'url' => $e->url,
                'user_agent' => $e->user_agent,
                'tenant' => $e->tenant?->nome,
                'ocorrencias' => $e->ocorrencias,
                'primeira_em' => $e->primeira_em->toIso8601String(),
                'ultima_em' => $e->ultima_em->toIso8601String(),
                'resolvido_em' => $e->resolvido_em?->toIso8601String(),
            ]);

        return Inertia::render('SuperAdmin/ErrosFrontend', [
            'erros' => $erros,
            'situacao' => $situacao,
            'resumo' => [
                'abertos' => ErroFrontend::whereNull('resolvido_em')->count(),
                'ultimas_24h' => ErroFrontend::where('ultima_em', '>=', now()->subDay())->count(),
            ],
        ]);
    }

    public function resolver(ErroFrontend $erro): RedirectResponse
    {
        $erro->update(['resolvido_em' => now()]);

        return back()->with('success', 'Erro marcado como resolvido. Se voltar a acontecer, ele reabre sozinho.');
    }

    public function destroy(ErroFrontend $erro): RedirectResponse
    {
        $erro->delete();

        return back()->with('success', 'Erro apagado.');
    }
}
