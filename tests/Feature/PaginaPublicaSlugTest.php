<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Support\SlugsReservados;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class PaginaPublicaSlugTest extends TestCase
{
    use RefreshDatabase;

    public function test_todo_caminho_de_primeiro_nivel_do_sistema_esta_reservado(): void
    {
        $faltando = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => explode('/', trim($route->uri(), '/'))[0])
            ->filter(fn (string $segmento) => $segmento !== '' && ! str_starts_with($segmento, '{'))
            ->unique()
            ->reject(fn (string $segmento) => SlugsReservados::contem($segmento))
            ->values()
            ->all();

        $this->assertSame([], $faltando, 'Adicione estes caminhos em App\Support\SlugsReservados.');
    }

    public function test_pagina_publica_nao_engole_rotas_do_sistema(): void
    {
        $rotas = Route::getRoutes();
        foreach (['/storage/agendar', '/login/agendar', '/webhook/disponibilidade', '/Painel', '/up'] as $caminho) {
            try {
                $nome = $rotas->match(Request::create($caminho))->getName();
            } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
                $nome = null;
            }
            $this->assertFalse(str_starts_with((string) $nome, 'publico.'), "{$caminho} caiu na página pública.");
        }

        $this->assertSame('publico.show', $rotas->match(Request::create('/barbearia-do-ze-a1b2c3'))->getName());
        $this->assertSame('publico.agendar', $rotas->match(Request::create('/loginho/agendar', 'POST'))->getName());
        $this->assertSame('webhook', $rotas->match(Request::create('/webhook/agendar', 'POST'))->getName());

        $this->get('/login')->assertOk()->assertInertia(fn ($page) => $page->component('Auth/Login'));
        $this->get('/precos')->assertOk();
        $this->get('/webhook')->assertNotFound();
        $this->get('/painel')->assertRedirect();
    }

    public function test_nao_salva_estabelecimento_com_slug_reservado(): void
    {
        try {
            Tenant::create(['nome' => 'Painel', 'slug' => 'painel', 'tipo_servico' => 'barbeiro']);
            $this->fail('Slug reservado não pode ser salvo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('slug', $e->errors());
        }

        $tenant = Tenant::create(['nome' => 'Barbearia', 'slug' => 'barbearia-ok', 'tipo_servico' => 'barbeiro']);
        $this->expectException(ValidationException::class);
        $tenant->update(['slug' => 'Login']);
    }

    public function test_gerar_slug_evita_slug_em_uso_e_usa_minusculas(): void
    {
        Tenant::create(['nome' => 'Barbearia do Zé', 'slug' => 'barbearia-do-ze-abc123', 'tipo_servico' => 'barbeiro']);
        Str::createRandomStringsUsingSequence(['abc123', 'XYZ789']);

        $slug = Tenant::gerarSlug('Barbearia do Zé');

        Str::createRandomStringsNormally();
        $this->assertSame('barbearia-do-ze-xyz789', $slug);
        $this->assertStringStartsWith('estabelecimento-', Tenant::gerarSlug('!!!'));
    }

    public function test_onboarding_gera_slug_que_nao_colide_com_rotas(): void
    {
        $this->post('/cadastro', [
            'nome_usuario' => 'Dono Teste',
            'email' => 'dono-slug@example.com',
            'senha' => 'senha12345',
            'senha_confirmation' => 'senha12345',
            'nome_estabelecimento' => 'Login',
            'tipo_servico' => 'barbeiro',
            'telefone' => '51999999999',
            'aceite_legal' => true,
        ])->assertRedirect();

        $slug = Tenant::firstOrFail()->slug;
        $this->assertMatchesRegularExpression('/^login-[a-z0-9]{6}$/', $slug);
        $this->assertFalse(SlugsReservados::contem($slug));
    }

    public function test_admin_cria_estabelecimento_com_slug_que_nao_colide_com_rotas(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);

        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('superadmin.tenants.store'), [
                'nome' => 'Painel',
                'tipo_servico' => 'barbeiro',
                'email_dono' => 'dono-admin@example.com',
                'senha_dono' => 'senha12345',
            ])->assertRedirect(route('superadmin.tenants.index'));

        $slug = Tenant::firstOrFail()->slug;
        $this->assertMatchesRegularExpression('/^painel-[a-z0-9]{4}$/', $slug);
        $this->assertFalse(SlugsReservados::contem($slug));
    }
}
