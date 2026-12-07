<?php

namespace Tests\Unit;

use App\Models\TokenUsage;
use Tests\TestCase;

class TokenUsageCustoTest extends TestCase
{
    private const USO_CONVERSA = [
        'input_tokens' => 2_000,
        'output_tokens' => 300,
        'cache_creation_input_tokens' => 4_000,
        'cache_read_input_tokens' => 10_000,
    ];

    public function test_custo_do_modelo_antigo(): void
    {
        // 2000*1 + 300*5 + 4000*1.25 + 10000*0.10 = 9500 por milhão
        $this->assertEqualsWithDelta(0.0095, TokenUsage::calcularCustoModelo('claude', 'claude-haiku-4-5-20251001', self::USO_CONVERSA), 1e-9);
        $this->assertEqualsWithDelta(0.0095, TokenUsage::calcularCustoModelo('claude', 'claude-haiku-4-5', self::USO_CONVERSA), 1e-9);
    }

    public function test_custo_do_modelo_novo_com_prompt_curto(): void
    {
        // 2000*0.10 + 300*0.50 + 4000*0.125 + 10000*0.01 = 950 por milhão
        $this->assertEqualsWithDelta(0.00095, TokenUsage::calcularCustoModelo('claude', 'claude-haiku-5-5', self::USO_CONVERSA), 1e-9);
    }

    public function test_modelo_novo_usa_a_tabela_de_prompt_longo_acima_de_100_mil_tokens(): void
    {
        $uso = ['input_tokens' => 60_000, 'output_tokens' => 1_000, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 50_000];

        // Prompt = 110 mil: 60000*0.50 + 1000*2.50 + 50000*0.05 = 35000 por milhão
        $this->assertEqualsWithDelta(0.035, TokenUsage::calcularCustoModelo('claude', 'claude-haiku-5-5', $uso), 1e-9);

        // Exatamente 100 mil ainda é prompt curto.
        $uso = ['input_tokens' => 100_000, 'output_tokens' => 0];
        $this->assertEqualsWithDelta(0.01, TokenUsage::calcularCustoModelo('claude', 'claude-haiku-5-5', $uso), 1e-9);
    }

    public function test_modelo_desconhecido_usa_o_preco_padrao_do_provider(): void
    {
        $this->assertEqualsWithDelta(0.0095, TokenUsage::calcularCustoModelo('claude', 'claude-qualquer', self::USO_CONVERSA), 1e-9);
        $this->assertSame(0.0, TokenUsage::calcularCustoModelo('provider-inexistente', 'x', self::USO_CONVERSA));
    }
}
