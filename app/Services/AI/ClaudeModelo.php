<?php

namespace App\Services\AI;

/**
 * O que um modelo Claude aceita na Messages API.
 *
 * Os modelos da família 5 em diante recusam com 400 parâmetros que a família 4.x
 * aceitava (temperature/top_p/top_k fora do padrão, thinking com budget_tokens,
 * prefill do assistente) e ligam o raciocínio por padrão. O perfil decide o que o
 * ClaudeProvider envia, para o mesmo código funcionar com os dois modelos.
 */
final readonly class ClaudeModelo
{
    public const EFFORTS = ['low', 'medium', 'high', 'xhigh', 'max'];

    private const LEGADO = ['raciocinio_adaptativo' => false, 'effort' => false, 'sampling' => true, 'prefill' => true, 'fator_tokens' => 1.0];

    private const ATUAL = ['raciocinio_adaptativo' => true, 'effort' => true, 'sampling' => false, 'prefill' => false, 'fator_tokens' => 1.3];

    public function __construct(
        public string $id,
        public bool $raciocinioAdaptativo,
        public bool $aceitaEffort,
        public bool $aceitaSampling,
        public bool $aceitaPrefill,
        /** Tokens do mesmo texto relativos ao tokenizer do Haiku 4.5 (1.0). */
        public float $fatorTokens = 1.0,
    ) {}

    public static function para(string $model): self
    {
        // Sem notação de ponto: IDs de plataforma ("anthropic.claude-...") têm ponto.
        $perfil = (config('ai.providers.claude.modelos') ?? [])[$model] ?? null;
        if (! is_array($perfil)) {
            $perfil = self::familia($model) >= 5 ? self::ATUAL : self::LEGADO;
        }
        $perfil = array_merge(self::LEGADO, $perfil);

        return new self(
            $model,
            (bool) $perfil['raciocinio_adaptativo'],
            (bool) $perfil['effort'],
            (bool) $perfil['sampling'],
            (bool) $perfil['prefill'],
            max(0.1, (float) $perfil['fator_tokens']),
        );
    }

    /** Nível de esforço configurado, ou null quando o modelo não aceita o parâmetro. */
    public function effort(): ?string
    {
        if (! $this->aceitaEffort) {
            return null;
        }

        $effort = strtolower(trim((string) config('ai.providers.claude.effort', 'low')));

        return in_array($effort, self::EFFORTS, true) ? $effort : 'low';
    }

    /**
     * Versão principal do modelo a partir do ID: "claude-haiku-5-5" → 5,
     * "claude-haiku-4-5-20251001" → 4, "claude-3-5-haiku-latest" → 3.
     * IDs com prefixo de plataforma ("anthropic.claude-...") também valem.
     */
    private static function familia(string $model): int
    {
        if (preg_match('/claude-(?:[a-z]+-)?(\d+)/', strtolower($model), $m) !== 1) {
            return 0;
        }

        return (int) $m[1];
    }
}
