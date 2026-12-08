<?php

namespace App\Http\Controllers;

use App\Support\PlanoCatalogo;
use App\Support\SegmentosLanding;
use Illuminate\Http\Response as HttpResponse;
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

    /** Páginas do site para o Google achar, incluindo as de cada ramo. */
    public function sitemap(): HttpResponse
    {
        $urls = [route('home'), route('precos')];
        foreach (SegmentosLanding::slugs() as $segmento) {
            $urls[] = route('landing.segmento', ['segmento' => $segmento]);
        }
        $urls[] = route('termos');
        $urls[] = route('privacidade');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.e($url).'</loc></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
