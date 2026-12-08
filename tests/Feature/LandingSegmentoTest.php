<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Support\PlanoCatalogo;
use App\Support\SegmentosLanding;
use App\Support\SlugsReservados;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LandingSegmentoTest extends TestCase
{
    use RefreshDatabase;

    public function test_cada_pagina_de_ramo_abre_com_o_tipo_certo(): void
    {
        foreach (SegmentosLanding::LISTA as $slug => $dados) {
            $this->get("/para/{$slug}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Segmento')
                    ->where('segmento', $slug)
                    ->where('tipoServico', $dados['tipo_servico'])
                    ->where('trialDias', PlanoCatalogo::diasTrial()));
        }
    }

    public function test_ramo_desconhecido_da_404(): void
    {
        $this->get('/para/padaria')->assertNotFound();
    }

    public function test_tipos_das_paginas_existem_no_cadastro(): void
    {
        foreach (SegmentosLanding::LISTA as $dados) {
            $this->assertContains($dados['tipo_servico'], Tenant::TIPOS_SERVICO);
        }
    }

    public function test_para_e_slug_reservado(): void
    {
        $this->assertContains('para', SlugsReservados::LISTA);
    }

    public function test_cadastro_vem_com_o_tipo_marcado(): void
    {
        $this->get('/cadastro?tipo=clinica')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Step1')
                ->where('tipoSugerido', 'clinica'));
    }

    public function test_cadastro_ignora_tipo_invalido(): void
    {
        foreach (['xpto', 'personalizado'] as $tipo) {
            $this->get("/cadastro?tipo={$tipo}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('tipoSugerido', null));
        }

        $this->get('/cadastro?tipo[]=clinica')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tipoSugerido', null));
    }

    public function test_sitemap_lista_as_paginas_de_ramo(): void
    {
        $resposta = $this->get('/sitemap.xml')->assertOk();

        $this->assertStringContainsString('application/xml', $resposta->headers->get('Content-Type'));
        foreach (SegmentosLanding::slugs() as $slug) {
            $resposta->assertSee(route('landing.segmento', ['segmento' => $slug]), false);
        }
        $resposta->assertSee(route('precos'), false);
    }

    public function test_robots_aponta_o_sitemap_e_esconde_o_painel(): void
    {
        $resposta = $this->get('/robots.txt')->assertOk();

        $this->assertStringContainsString('text/plain', $resposta->headers->get('Content-Type'));
        $resposta->assertSee('Sitemap: '.route('sitemap'), false);
        $resposta->assertSee('Disallow: /painel', false);
        $resposta->assertDontSee('Disallow: /para', false);
    }

    public function test_paginas_de_venda_tem_previa_do_link(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<meta property="og:image" content="'.asset('images/og.png').'">', false);

        $this->get('/para/clinicas')->assertOk()
            ->assertSee('property="og:title" content="'.e(SegmentosLanding::LISTA['clinicas']['titulo']), false);

        $this->assertFileExists(public_path('images/og.png'));
        $this->assertFileExists(public_path('apple-touch-icon.png'));
    }
}
