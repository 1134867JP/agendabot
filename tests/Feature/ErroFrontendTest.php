<?php

namespace Tests\Feature;

use App\Models\ErroFrontend;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ErroFrontendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErroFrontendTest extends TestCase
{
    use RefreshDatabase;

    private function relato(array $extra = []): array
    {
        return [
            'origem' => 'react',
            'mensagem' => "TypeError: Cannot read properties of undefined (reading 'nome')",
            'stack' => "TypeError: Cannot read properties of undefined (reading 'nome')\n    at DetalheModal (https://agendou.app/build/assets/Agenda-AbC12345.js:1:2345)\n    at renderWithHooks (https://agendou.app/build/assets/app-ZyX98765.js:9:100)",
            'componente_stack' => "\n    at DetalheModal\n    at Agenda",
            'url' => '/painel/agenda?data=2026-12-09#topo',
            ...$extra,
        ];
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super_admin' => true])->save();

        return $user;
    }

    public function test_registra_erro_do_painel_com_estabelecimento_e_usuario(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::create(['nome' => 'B', 'slug' => 'b', 'tipo_servico' => 'barbeiro', 'ativo' => true, 'subscription_status' => 'active']);
        $tenant->users()->attach($user->id, ['papel' => 'admin']);

        $this->actingAs($user)->withSession(['tenant_id' => $tenant->id])
            ->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) Safari/605.1')
            ->postJson(route('erros-frontend.store'), $this->relato())
            ->assertNoContent();

        $erro = ErroFrontend::sole();
        $this->assertSame('react', $erro->origem);
        $this->assertSame('/painel/agenda', $erro->url);
        $this->assertSame($tenant->id, $erro->tenant_id);
        $this->assertSame($user->id, $erro->user_id);
        $this->assertSame(1, $erro->ocorrencias);
        $this->assertStringContainsString('iPhone', $erro->user_agent);
    }

    public function test_aceita_sendbeacon_sem_csrf_e_sem_login(): void
    {
        $this->call('POST', route('erros-frontend.store'), [], [], [], ['CONTENT_TYPE' => 'text/plain'], json_encode($this->relato(['origem' => 'janela'])))
            ->assertNoContent();

        $this->assertDatabaseHas('erros_frontend', ['origem' => 'janela', 'tenant_id' => null, 'user_id' => null]);
    }

    public function test_agrupa_o_mesmo_erro_mesmo_com_build_e_ids_diferentes(): void
    {
        $this->postJson(route('erros-frontend.store'), $this->relato())->assertNoContent();
        $this->postJson(route('erros-frontend.store'), $this->relato([
            'stack' => str_replace(['AbC12345', ':1:2345'], ['QwE67890', ':1:9999'], $this->relato()['stack']),
        ]))->assertNoContent();
        $this->postJson(route('erros-frontend.store'), $this->relato(['mensagem' => 'Erro: item 12 não existe']))->assertNoContent();
        $this->postJson(route('erros-frontend.store'), $this->relato(['mensagem' => 'Erro: item 13 não existe']))->assertNoContent();

        $this->assertSame(2, ErroFrontend::count());
        $this->assertSame([2, 2], ErroFrontend::orderBy('id')->pluck('ocorrencias')->all());
    }

    public function test_erro_resolvido_que_volta_reabre(): void
    {
        $this->postJson(route('erros-frontend.store'), $this->relato());
        ErroFrontend::query()->update(['resolvido_em' => now()]);

        $this->postJson(route('erros-frontend.store'), $this->relato());

        $erro = ErroFrontend::sole();
        $this->assertNull($erro->resolvido_em);
        $this->assertSame(2, $erro->ocorrencias);
    }

    public function test_mascara_email_e_telefone(): void
    {
        $this->postJson(route('erros-frontend.store'), $this->relato([
            'mensagem' => 'Falhou para joao@exemplo.com no número +55 (54) 99111-0002',
            'stack' => null,
        ]));

        $this->assertSame('Falhou para [email] no número [número]', ErroFrontend::sole()->mensagem);
    }

    public function test_ignora_ruido_de_extensao_e_rede(): void
    {
        foreach (['Script error.', 'ResizeObserver loop limit exceeded', 'Failed to fetch'] as $mensagem) {
            $this->postJson(route('erros-frontend.store'), $this->relato(['mensagem' => $mensagem, 'stack' => null]))->assertNoContent();
        }
        $this->postJson(route('erros-frontend.store'), $this->relato(['stack' => 'at x (chrome-extension://abc/content.js:1:1)']));

        $this->assertSame(0, ErroFrontend::count());
    }

    public function test_rejeita_relato_invalido(): void
    {
        $this->postJson(route('erros-frontend.store'), ['origem' => 'servidor', 'mensagem' => 'x'])->assertStatus(422);
        $this->postJson(route('erros-frontend.store'), ['origem' => 'react'])->assertStatus(422);
        $this->assertSame(0, ErroFrontend::count());
    }

    public function test_limite_de_erros_novos_por_dia(): void
    {
        $servico = app(ErroFrontendService::class);
        for ($i = 0; $i < ErroFrontendService::MAX_NOVOS_POR_DIA; $i++) {
            ErroFrontend::create([
                'fingerprint' => "fp{$i}", 'origem' => 'janela', 'mensagem' => "e{$i}", 'primeira_em' => now(), 'ultima_em' => now(),
            ]);
        }

        $this->assertNull($servico->registrar(['origem' => 'janela', 'mensagem' => 'Erro inédito'], null, null, null));
        $this->assertSame(ErroFrontendService::MAX_NOVOS_POR_DIA, ErroFrontend::count());
    }

    public function test_limita_envios_por_minuto(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->postJson(route('erros-frontend.store'), $this->relato())->assertNoContent();
        }

        $this->postJson(route('erros-frontend.store'), $this->relato())->assertStatus(429);
    }

    public function test_super_admin_ve_resolve_e_apaga(): void
    {
        $admin = $this->superAdmin();
        $this->postJson(route('erros-frontend.store'), $this->relato());
        $erro = ErroFrontend::sole();

        $this->actingAs($admin)->get(route('superadmin.erros-frontend.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('SuperAdmin/ErrosFrontend')
                ->where('situacao', 'abertos')
                ->where('resumo.abertos', 1)
                ->where('erros.data.0.mensagem', $erro->mensagem));

        $this->actingAs($admin)->patch(route('superadmin.erros-frontend.resolver', $erro))->assertSessionHas('success');
        $this->assertNotNull($erro->fresh()->resolvido_em);

        $this->actingAs($admin)->get(route('superadmin.erros-frontend.index', ['situacao' => 'resolvidos']))
            ->assertInertia(fn ($page) => $page->has('erros.data', 1)->where('resumo.abertos', 0));

        $this->actingAs($admin)->delete(route('superadmin.erros-frontend.destroy', $erro))->assertSessionHas('success');
        $this->assertModelMissing($erro);
    }

    public function test_dono_de_estabelecimento_nao_acessa_a_tela(): void
    {
        $this->actingAs(User::factory()->create())->get(route('superadmin.erros-frontend.index'))->assertForbidden();
    }
}
