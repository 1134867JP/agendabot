<?php

namespace App\Http\Controllers;

use App\Support\PlanoCatalogo;
use App\Support\SegmentosLanding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        // Quem já está logado vai direto para o sistema, não para a página de venda.
        if ($request->user()) {
            return $request->session()->has('tenant_id')
                ? redirect()->route('tenant.dashboard')
                : redirect()->route('dashboard');
        }

        return Inertia::render('Home', [
            'trialDias' => PlanoCatalogo::diasTrial(),
        ]);
    }

    public function segmento(string $segmento): Response
    {
        $dados = SegmentosLanding::encontrar($segmento);
        abort_if($dados === null, 404);

        return Inertia::render('Segmento', [
            'segmento' => $segmento,
            'tipoServico' => $dados['tipo_servico'],
            'trialDias' => PlanoCatalogo::diasTrial(),
        ])->withViewData(['meta' => [
            'titulo' => $dados['titulo'].' | Agendabot',
            'descricao' => $dados['descricao'],
        ]]);
    }

    public function precos(): Response
    {
        return Inertia::render('Precos', [
            'planos' => PlanoCatalogo::publico(),
            'trialDias' => PlanoCatalogo::diasTrial(),
            'mesesPagosNoAnual' => PlanoCatalogo::MESES_PAGOS_NO_ANUAL,
            'valorMinimoCobranca' => (float) config('services.asaas.valor_minimo_cobranca', 5.00),
        ])->withViewData(['meta' => [
            'titulo' => 'Preços | Agendabot',
            'descricao' => 'Planos para agendar pelo WhatsApp, com '.PlanoCatalogo::diasTrial().' dias grátis para testar.',
        ]]);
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

    /**
     * robots.txt gerado pelo Laravel para apontar o sitemap com o domínio certo
     * (APP_URL) e tirar das buscas as áreas que só servem para quem está logado.
     * As páginas públicas de agendamento (/{slug}) continuam liberadas.
     */
    public function robots(): HttpResponse
    {
        $linhas = [
            'User-agent: *',
            'Disallow: /painel',
            'Disallow: /dashboard',
            'Disallow: /superadmin',
            'Disallow: /profile',
            'Disallow: /tenants',
            'Disallow: /cadastro/',
            '',
            'Sitemap: '.route('sitemap'),
        ];

        return response(implode("\n", $linhas)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
