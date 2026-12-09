<?php

namespace Tests\Feature;

use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\Profissional;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TempoRealSseTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $dono;

    protected function setUp(): void
    {
        parent::setUp();
        // Um ciclo só: o teste não espera o stream inteiro.
        config(['services.tempo_real.sse' => true, 'services.tempo_real.duracao_segundos' => 0]);

        $this->dono = User::factory()->create();
        $this->tenant = $this->criarTenant('barbearia-sse');
        $this->tenant->users()->attach($this->dono->id, ['papel' => 'admin']);
    }

    private function criarTenant(string $slug): Tenant
    {
        return Tenant::create(['nome' => $slug, 'slug' => $slug, 'tipo_servico' => 'barbeiro', 'ativo' => true, 'subscription_status' => 'active']);
    }

    private function conversaNaoLida(Tenant $tenant, string $telefone, string $texto, array $extra = []): Conversa
    {
        $conversa = Conversa::create([
            'tenant_id' => $tenant->id, 'telefone_cliente' => $telefone, 'status_v2' => 'ativa', 'ultima_mensagem_em' => now(), ...$extra,
        ]);
        Mensagem::create(['conversa_id' => $conversa->id, 'remetente' => 'cliente', 'tipo' => 'texto', 'conteudo' => $texto, 'enviada_em' => now()]);

        return $conversa;
    }

    /** @return array<int, array{event: string|null, data: array<string, mixed>|null}> */
    private function eventos(string $conteudo): array
    {
        return collect(preg_split("/\n\n/", trim($conteudo)))
            ->map(function (string $bloco) {
                preg_match('/^event: (.+)$/m', $bloco, $evento);
                preg_match('/^data: (.+)$/m', $bloco, $dados);

                return ['event' => $evento[1] ?? null, 'data' => isset($dados[1]) ? json_decode($dados[1], true) : null];
            })
            ->filter(fn ($e) => $e['event'] !== null)
            ->values()
            ->all();
    }

    private function abrirStream(?User $user = null)
    {
        return $this->actingAs($user ?? $this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.conversas.eventos'));
    }

    public function test_stream_envia_as_mesmas_notificacoes_do_polling(): void
    {
        $this->conversaNaoLida($this->tenant, '5554999990001', 'Tem horário amanhã?');

        $resposta = $this->abrirStream()->assertOk();
        $this->assertStringStartsWith('text/event-stream', $resposta->headers->get('Content-Type'));
        $this->assertSame('no', $resposta->headers->get('X-Accel-Buffering'));

        $conteudo = $resposta->streamedContent();
        $this->assertStringStartsWith("retry: 3000\n\n", $conteudo);

        $eventos = $this->eventos($conteudo);
        $this->assertCount(1, $eventos);
        $this->assertSame('notificacoes', $eventos[0]['event']);
        $this->assertSame(1, $eventos[0]['data']['conversas_nao_lidas']);
        $this->assertSame('Tem horário amanhã?', $eventos[0]['data']['preview'][0]['preview']);

        $polling = $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->getJson(route('tenant.conversas.notificacoes'))->json();
        $this->assertSame($polling, $eventos[0]['data']);
    }

    public function test_nao_mistura_estabelecimentos(): void
    {
        $this->conversaNaoLida($this->criarTenant('outra'), '5554999990002', 'Conversa de outro lugar');

        $eventos = $this->eventos($this->abrirStream()->streamedContent());

        $this->assertSame(0, $eventos[0]['data']['conversas_nao_lidas']);
        $this->assertSame([], $eventos[0]['data']['preview']);
    }

    public function test_profissional_so_recebe_as_proprias_conversas(): void
    {
        $user = User::factory()->create();
        $this->tenant->users()->attach($user->id, ['papel' => 'profissional']);
        $joao = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'João', 'ativo' => true, 'user_id' => $user->id]);
        $pedro = Profissional::create(['tenant_id' => $this->tenant->id, 'nome' => 'Pedro', 'ativo' => true]);
        $this->conversaNaoLida($this->tenant, '5554999990003', 'Para o João', ['profissional_id' => $joao->id]);
        $this->conversaNaoLida($this->tenant, '5554999990004', 'Para o Pedro', ['profissional_id' => $pedro->id]);

        $eventos = $this->eventos($this->abrirStream($user)->streamedContent());

        $this->assertSame(1, $eventos[0]['data']['conversas_nao_lidas']);
        $this->assertSame('Para o João', $eventos[0]['data']['preview'][0]['preview']);
    }

    public function test_desligado_responde_204_para_o_painel_voltar_ao_polling(): void
    {
        config(['services.tempo_real.sse' => false]);

        $this->abrirStream()->assertNoContent();
    }

    public function test_exige_login_e_estabelecimento(): void
    {
        $this->get(route('tenant.conversas.eventos'))->assertRedirect(route('login'));
    }

    public function test_painel_recebe_a_chave_do_tempo_real(): void
    {
        $this->actingAs($this->dono)->withSession(['tenant_id' => $this->tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertInertia(fn ($page) => $page->where('tempoRealSse', true));
    }
}
