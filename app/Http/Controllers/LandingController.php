<?php

namespace App\Http\Controllers;

use App\Support\PlanoCatalogo;
use App\Support\SegmentosLanding;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Home');
    }

    public function segmento(string $segmento): Response
    {
        $dados = SegmentosLanding::encontrar($segmento);
        abort_if($dados === null, 404);

        return Inertia::render('Segmento', [
            'segmento' => $segmento,
            'tipoServico' => $dados['tipo_servico'],
            'trialDias' => PlanoCatalogo::diasTrial(),
        ]);
    }

    public function precos(): Response
    {
        return Inertia::render('Precos', [
            'planos' => PlanoCatalogo::publico(),
            'trialDias' => PlanoCatalogo::diasTrial(),
            'mesesPagosNoAnual' => PlanoCatalogo::MESES_PAGOS_NO_ANUAL,
            'valorMinimoCobranca' => (float) config('services.asaas.valor_minimo_cobranca', 5.00),
        ]);
    }
}
