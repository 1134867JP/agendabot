<?php

namespace Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * Não há global scope nem scoped bindings: o isolamento entre estabelecimentos depende de cada
 * método conferir o dono do model recebido por route binding. Este teste percorre TODAS as
 * rotas do painel (middleware `tenant`) e falha quando um método que recebe um model do
 * tenant não contém nenhuma checagem — o que pegaria um endpoint novo esquecido.
 *
 * É uma trava de regressão baseada no texto do método, não uma prova: não detecta `int $id` com
 * `find()` sem escopo, nem uma checagem presente porém errada (qualquer `->users()` a satisfaz).
 */
class TenantIsolamentoRotasTest extends TestCase
{
    /** Métodos que recebem o model mas, comprovadamente, não leem nem alteram nada dele. */
    private const IGNORA_O_MODEL = [
        'App\Http\Controllers\Tenant\RecursoController@edit',
    ];

    public function test_toda_rota_do_painel_com_model_checa_o_dono(): void
    {
        $semChecagem = [];
        $verificados = 0;

        foreach (RouteFacade::getRoutes() as $rota) {
            if (! $this->rotaDoPainel($rota)) {
                continue;
            }

            [$classe, $metodo] = $this->controlador($rota);
            if (! $classe) {
                continue;
            }

            $reflexo = new ReflectionMethod($classe, $metodo);
            $recebeModel = collect($reflexo->getParameters())->contains(function ($p) {
                $tipo = $p->getType();

                return $tipo instanceof ReflectionNamedType
                    && ! $tipo->isBuiltin()
                    && is_subclass_of($tipo->getName(), Model::class);
            });

            if (! $recebeModel || in_array("{$classe}@{$metodo}", self::IGNORA_O_MODEL, true)) {
                continue;
            }

            $verificados++;

            if (! $this->fazChecagemDeDono($reflexo)) {
                $semChecagem["{$classe}@{$metodo}"] = $rota->uri();
            }
        }

        $this->assertGreaterThan(30, $verificados, 'O teste deveria cobrir dezenas de rotas; a detecção quebrou?');
        $this->assertSame([], $semChecagem, "Rotas com model binding sem checagem de dono do tenant:\n".json_encode($semChecagem, JSON_PRETTY_PRINT));
    }

    private function rotaDoPainel(Route $rota): bool
    {
        return in_array('tenant', $rota->gatherMiddleware(), true);
    }

    /** @return array{0: ?class-string, 1: ?string} */
    private function controlador(Route $rota): array
    {
        $acao = $rota->getActionName();
        if (! str_contains($acao, '@')) {
            return [null, null];
        }

        return explode('@', $acao, 2);
    }

    private function fazChecagemDeDono(ReflectionMethod $metodo): bool
    {
        $arquivo = file($metodo->getFileName());
        $corpo = implode('', array_slice($arquivo, $metodo->getStartLine(), $metodo->getEndLine() - $metodo->getStartLine()));

        return (bool) preg_match('/\$\w+->tenant_id|TenantAccess::assert\w+\(|->users\(\)/', $corpo);
    }
}
