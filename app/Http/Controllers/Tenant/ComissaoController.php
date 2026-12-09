<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\ComissaoService;
use App\Support\Csv;
use App\Support\TenantAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fechamento da equipe: o dono vê todos; o profissional vê só a própria linha.
 */
class ComissaoController extends Controller
{
    public function __construct(private ComissaoService $comissoes) {}

    public function index(Request $request): Response
    {
        $tenant = app('tenant');
        [$de, $ate, $profissionalId] = $this->filtros($request, $tenant);

        return Inertia::render('Tenant/Comissoes', [
            'relatorio' => $this->comissoes->relatorio($tenant, $de, $ate, $profissionalId),
            'filtros' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString()],
            'podeEditar' => $profissionalId === null,
        ]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $tenant = app('tenant');
        [$de, $ate, $profissionalId] = $this->filtros($request, $tenant);
        $relatorio = $this->comissoes->relatorio($tenant, $de, $ate, $profissionalId);
        $nome = "comissoes-{$de->format('Y-m-d')}-a-{$ate->format('Y-m-d')}.csv";
        $dinheiro = fn (?float $valor) => $valor === null ? '' : number_format($valor, 2, ',', '');

        return response()->streamDownload(function () use ($relatorio, $dinheiro) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF"); // Excel abre acentos certo com BOM
            fputcsv($saida, ['Profissional', 'Atendimentos', 'Faturamento', 'Comissão (%)', 'Comissão', 'Ticket médio', 'Faltas', 'Cancelados'], ';');
            foreach ($relatorio['linhas'] as $linha) {
                fputcsv($saida, Csv::row([
                    $linha['nome'],
                    $linha['atendimentos'],
                    $dinheiro($linha['faturamento']),
                    $linha['comissao_percentual'] === null ? '' : number_format($linha['comissao_percentual'], 2, ',', ''),
                    $dinheiro($linha['comissao']),
                    $dinheiro($linha['ticket_medio']),
                    $linha['faltas'],
                    $linha['cancelados'],
                ]), ';');
            }
            $t = $relatorio['totais'];
            fputcsv($saida, ['Total', $t['atendimentos'], $dinheiro($t['faturamento']), '', $dinheiro($t['comissao']), '', $t['faltas'], $t['cancelados']], ';');
            fclose($saida);
        }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: Carbon, 1: Carbon, 2: ?int} */
    private function filtros(Request $request, Tenant $tenant): array
    {
        $papel = TenantAccess::papel($tenant);
        abort_unless(in_array($papel, ['admin', 'profissional'], true), 403);

        $request->validate([
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
        ]);

        $tz = $tenant->resolvedTimezone();
        $hoje = Carbon::now($tz);
        $de = $request->filled('de') ? Carbon::parse($request->de, $tz) : $hoje->copy()->startOfMonth();
        $ate = $request->filled('ate') ? Carbon::parse($request->ate, $tz) : $hoje->copy();
        if ($de->diffInDays($ate) > 366) {
            $de = $ate->copy()->subYear();
        }

        return [$de, $ate, TenantAccess::profissionalId($tenant)];
    }
}
