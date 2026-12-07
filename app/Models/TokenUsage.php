<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TokenUsage extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'provider', 'model',
        'input_tokens', 'output_tokens',
        'cache_creation_input_tokens', 'cache_read_input_tokens',
        'cost_usd', 'latency_ms', 'request_id', 'created_at',
    ];

    protected $casts = [
        'cost_usd' => 'decimal:8',
        'created_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Custo em USD de uma chamada, pelo preço do provider/modelo em config/ai.php.
     * Modelos com duas tabelas (ver "acima_de") usam a maior quando o prompt da
     * chamada (entrada + cache gravado + cache lido) passa do limite.
     */
    public static function calcularCustoModelo(string $provider, string $model, array $usage): float
    {
        $input = (int) ($usage['input_tokens'] ?? 0);
        $cacheWrite = (int) ($usage['cache_creation_input_tokens'] ?? 0);
        $cacheRead = (int) ($usage['cache_read_input_tokens'] ?? 0);
        $pricing = self::precosModelo($provider, $model, $input + $cacheWrite + $cacheRead);

        return round(
            ($input / 1_000_000) * $pricing['input']
            + ((int) ($usage['output_tokens'] ?? 0) / 1_000_000) * $pricing['output']
            + ($cacheWrite / 1_000_000) * $pricing['cache_write']
            + ($cacheRead / 1_000_000) * $pricing['cache_read'],
            8,
        );
    }

    /**
     * Preço (USD por milhão de tokens) do modelo. Com $tokensPrompt informado e
     * acima do limite da tabela "acima_de", devolve a tabela de prompt longo.
     *
     * @return array{input: float|int, output: float|int, cache_write: float|int, cache_read: float|int}
     */
    public static function precosModelo(string $provider, string $model, ?int $tokensPrompt = null): array
    {
        $providerPricing = config("ai.pricing.{$provider}", []);
        $pricing = ($providerPricing[$model] ?? null)
            ?? ($providerPricing['default'] ?? null)
            ?? ['input' => 0, 'output' => 0, 'cache_write' => 0, 'cache_read' => 0];

        $longo = $pricing['acima_de'] ?? null;
        if ($tokensPrompt !== null && is_array($longo) && $tokensPrompt > (int) ($longo['tokens_prompt'] ?? PHP_INT_MAX)) {
            $pricing = $longo;
        }

        return [
            'input' => $pricing['input'] ?? 0,
            'output' => $pricing['output'] ?? 0,
            'cache_write' => $pricing['cache_write'] ?? 0,
            'cache_read' => $pricing['cache_read'] ?? 0,
        ];
    }
}
