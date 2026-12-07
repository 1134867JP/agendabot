<?php

namespace Tests\Unit;

use App\Services\IntencaoService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IntencaoPreferenciaMensagensTest extends TestCase
{
    /**
     * @return array<string, array{string, ?string}>
     */
    public static function mensagens(): array
    {
        return [
            'sair' => ['sair', 'sair'],
            'SAIR' => ['SAIR', 'sair'],
            'Sair.' => ['Sair.', 'sair'],
            'espaços e emoji' => ['  sair 🙏 ', 'sair'],
            'parar' => ['Parar!', 'sair'],
            'pare' => ['pare', 'sair'],
            'stop' => ['STOP', 'sair'],
            'cancelar lembretes' => ['cancelar lembretes', 'sair'],
            'acento' => ['Não quero mais lembretes', 'sair'],
            'voltar' => ['voltar', 'voltar'],
            'VOLTAR' => ['VOLTAR', 'voltar'],
            'voltar a receber' => ['Voltar a receber.', 'voltar'],
            'frase com sair' => ['posso sair mais cedo?', null],
            'sair no fim da frase' => ['vou sair', null],
            'cancelar sozinho' => ['cancelar', null],
            'voltar na frase' => ['quero voltar amanhã', null],
            'vazio' => ['', null],
        ];
    }

    #[DataProvider('mensagens')]
    public function test_detecta_somente_o_comando_sozinho(string $mensagem, ?string $esperado): void
    {
        $this->assertSame($esperado, (new IntencaoService)->detectarPreferenciaMensagens($mensagem));
    }
}
