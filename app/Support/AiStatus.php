<?php

namespace App\Support;

use App\Models\TokenUsage;
use App\Services\AI\ProvedoresPermitidos;

class AiStatus
{
    private const LABELS = [
        'claude' => 'Claude',
    ];

    /**
     * Provedores removidos (LGPD). Só rotulam registros históricos de token_usages
     * na tela do super admin; nunca são chamados.
     */
    private const LABELS_HISTORICOS = [
        'gemini' => 'Gemini (histórico)',
        'groq' => 'Groq (histórico)',
        'groq_qwen' => 'Groq / Qwen (histórico)',
        'groq_gpt_oss' => 'Groq / GPT-OSS (histórico)',
        'cloudflare' => 'Cloudflare Workers AI (histórico)',
        'openrouter' => 'OpenRouter (histórico)',
    ];

    public static function resumo(): array
    {
        $providerPadrao = ProvedoresPermitidos::principal(config('ai.default_provider', 'claude'));
        $fallbacks = ProvedoresPermitidos::filtrar((array) config('ai.fallback_providers', []));
        $ultimaChamada = TokenUsage::query()
            ->latest()
            ->first(['provider', 'model', 'created_at']);

        return [
            'padrao' => self::provider($providerPadrao),
            'fallbacks' => array_map(self::provider(...), $fallbacks),
            'ultima_chamada' => $ultimaChamada ? [
                'provider' => $ultimaChamada->provider,
                'label' => self::label($ultimaChamada->provider),
                'model' => $ultimaChamada->model,
                'em' => $ultimaChamada->created_at->toIso8601String(),
            ] : null,
        ];
    }

    private static function provider(string $provider): array
    {
        return [
            'provider' => $provider,
            'label' => self::label($provider),
            'model' => (string) config("ai.providers.{$provider}.model", ''),
            'configurado' => filled(config("ai.providers.{$provider}.key")),
        ];
    }

    private static function label(string $provider): string
    {
        return self::LABELS[$provider] ?? self::LABELS_HISTORICOS[$provider] ?? ucfirst($provider);
    }
}
