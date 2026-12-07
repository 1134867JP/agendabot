<?php

namespace App\Http\Controllers;

use App\Support\PlanoCatalogo;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Home');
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
