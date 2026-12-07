<?php

namespace Tests\Unit;

use App\Services\IntencaoService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IntencaoConfirmacaoTest extends TestCase
{
    /**
     * @return array<string, array{string, ?string}>
     */
    public static function mensagens(): array
    {
        $sim = IntencaoService::CONFIRMAR;
        $nao = IntencaoService::CANCELAR;

        return [
            'SIM' => ['SIM', $sim],
            'sim' => ['sim', $sim],
            'Sim.' => ['Sim.', $sim],
            's' => ['s', $sim],
            'siiim' => ['Siiim!!', $sim],
            'confirmo' => ['confirmo', $sim],
            '✅ CONFIRMO' => ['✅ CONFIRMO', $sim],
            'ok' => ['ok', $sim],
            'OK obrigado' => ['OK, obrigado!', $sim],
            'joinha' => ['👍', $sim],
            'joinha com tom de pele' => ['👍🏾👍🏾', $sim],
            'pode ser' => ['pode ser', $sim],
            'sim confirmo' => ['sim confirmo', $sim],
            'tá bom' => ['Tá bom', $sim],
            'com certeza' => ['Com certeza! Obrigada', $sim],
            'bom dia, sim' => ['Bom dia, sim', $sim],
            'vou sim' => ['vou sim', $sim],
            'NÃO' => ['NÃO', $nao],
            'nao' => ['nao', $nao],
            'não.' => ['não.', $nao],
            'n' => ['n', $nao],
            'não vou' => ['não vou', $nao],
            'não posso' => ['Não posso', $nao],
            'não vou poder ir' => ['não vou poder ir, desculpa', $nao],
            'cancela' => ['cancela', $nao],
            '❌ CANCELAR' => ['❌ CANCELAR', $nao],
            'pode cancelar' => ['pode cancelar por favor', $nao],
            'não, obrigado' => ['Não, obrigado', $nao],
            'infelizmente não' => ['infelizmente não', $nao],
            'sim mas' => ['sim, mas posso ir às 16h?', null],
            'não sei' => ['não sei', null],
            'pode ser mais tarde' => ['pode ser mais tarde?', null],
            'talvez' => ['talvez', null],
            'sim e não' => ['sim não', null],
            'ok pode cancelar' => ['ok, pode cancelar', null],
            'quero remarcar' => ['quero remarcar', null],
            'só cortesia' => ['obrigado', null],
            'vazio' => ['   ', null],
            'emoji neutro' => ['🙂', null],
            'não quero mais lembretes' => ['não quero mais lembretes', null],
        ];
    }

    #[DataProvider('mensagens')]
    public function test_detecta_resposta_ao_pedido_de_confirmacao(string $mensagem, ?string $esperado): void
    {
        $this->assertSame($esperado, (new IntencaoService)->detectarConfirmacao($mensagem));
    }
}
