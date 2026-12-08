<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * LGPD: Gemini, OpenRouter, Cloudflare Workers AI e Groq foram removidos; só o
 * Claude é aceito. Remove de tenants.configuracoes.ai o provider, os fallbacks e os
 * models desses provedores. O resto (limites, provider/model do Claude) é mantido.
 */
return new class extends Migration
{
    private const REMOVIDOS = ['gemini', 'groq', 'groq_qwen', 'groq_gpt_oss', 'cloudflare', 'openrouter'];

    public function up(): void
    {
        DB::table('tenants')->whereNotNull('configuracoes')->orderBy('id')->each(function ($tenant) {
            $configuracoes = json_decode((string) $tenant->configuracoes, true);
            $ai = is_array($configuracoes) ? ($configuracoes['ai'] ?? null) : null;
            if (! is_array($ai)) {
                return;
            }

            $original = $ai;

            if (isset($ai['provider']) && in_array($ai['provider'], self::REMOVIDOS, true)) {
                unset($ai['provider']);
            }

            if (isset($ai['fallback_providers'])) {
                $lista = is_array($ai['fallback_providers'])
                    ? $ai['fallback_providers']
                    : array_map('trim', explode(',', (string) $ai['fallback_providers']));
                $lista = array_values(array_filter($lista, fn ($p) => ! in_array($p, self::REMOVIDOS, true) && filled($p)));
                if ($lista === []) {
                    unset($ai['fallback_providers']);
                } else {
                    $ai['fallback_providers'] = $lista;
                }
            }

            if (isset($ai['models']) && is_array($ai['models'])) {
                $ai['models'] = array_diff_key($ai['models'], array_flip(self::REMOVIDOS));
                if ($ai['models'] === []) {
                    unset($ai['models']);
                }
            }

            if ($ai === $original) {
                return;
            }

            if ($ai === []) {
                unset($configuracoes['ai']);
            } else {
                $configuracoes['ai'] = $ai;
            }

            DB::table('tenants')->where('id', $tenant->id)->update([
                'configuracoes' => json_encode($configuracoes, JSON_UNESCAPED_UNICODE),
            ]);
        });
    }

    /**
     * Sem volta: os provedores foram removidos do sistema e os valores antigos não
     * têm mais efeito (e não devem ser restaurados).
     */
    public function down(): void {}
};
