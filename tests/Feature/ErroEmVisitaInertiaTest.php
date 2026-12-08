<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Num clique dentro do painel, o Inertia mostrava a página de erro numa janela
 * sobreposta cujos botões não funcionavam. Agora volta para a tela anterior
 * com um aviso.
 */
class ErroEmVisitaInertiaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_teste/quebra', fn () => throw new RuntimeException('bug'));
        Route::middleware('web')->get('/_teste/negado', fn () => abort(403));
    }

    private function versao(): string
    {
        return (string) app(HandleInertiaRequests::class)->version(request());
    }

    public function test_erro_em_visita_inertia_volta_para_a_tela_anterior_com_aviso(): void
    {
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versao(), 'Referer' => url('/painel/clientes')])
            ->get('/_teste/quebra')
            ->assertRedirect(url('/painel/clientes'))
            ->assertSessionHas('erro', 'Algo deu errado e não foi possível concluir. Nossa equipe já foi avisada.');

        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versao(), 'Referer' => url('/painel')])
            ->get('/_teste/negado')
            ->assertRedirect(url('/painel'))
            ->assertSessionHas('erro', 'Você não tem permissão para fazer isso.');
    }

    public function test_sem_pagina_anterior_vai_para_o_painel_certo(): void
    {
        $superAdmin = new User(['name' => 'SA', 'email' => 'sa@x.com']);
        $superAdmin->is_super_admin = true;

        $this->actingAs($superAdmin)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versao()])
            ->get('/_teste/quebra')
            ->assertRedirect(route('superadmin.dashboard'));
    }

    public function test_nao_volta_para_outro_site(): void
    {
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versao(), 'Referer' => url('/').'.golpe.com/painel'])
            ->get('/_teste/quebra')
            ->assertRedirect(url('/dashboard'));
    }

    public function test_pagina_de_erro_comum_tem_botoes_que_funcionam(): void
    {
        $html = $this->get('/_teste/quebra')->assertStatus(500)->getContent();

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('href="'.url('/_teste/quebra').'" target="_top"', $html);
    }
}
