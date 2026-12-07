<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\CobrancaBotService;
use Illuminate\Http\JsonResponse;

class CobrancaController extends Controller
{
    public function resumo(CobrancaBotService $cobrancas): JsonResponse
    {
        $tenant = app('tenant');
        $estimativa = $cobrancas->estimativaMesAtual($tenant);

        $historico = $tenant->cobrancasBot()
            ->orderByDesc('periodo')
            ->limit(6)
            ->get(['periodo', 'quantidade_agendamentos', 'valor_total', 'status']);

        return response()->json([
            'agendamentos_mes' => $estimativa['quantidade'],
            'taxa' => $estimativa['taxa'],
            'estimativa' => $estimativa['valor'],
            'historico' => $historico,
        ]);
    }
}
