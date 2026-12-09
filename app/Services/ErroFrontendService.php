<?php

namespace App\Services;

use App\Models\ErroFrontend;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Registra erros de JavaScript do navegador, agrupando os repetidos. */
class ErroFrontendService
{
    /** Erros grupos novos aceitos por dia: protege a tabela de lixo em massa. */
    public const MAX_NOVOS_POR_DIA = 300;

    /** Ruído conhecido que não indica defeito do app. */
    private const IGNORAR = [
        '/^Script error\.?$/i',
        '/ResizeObserver loop/i',
        '/chrome-extension:|moz-extension:|safari-extension:/i',
        '/^(Load failed|Failed to fetch|NetworkError when attempting to fetch resource\.?)$/i',
        '/Importing a module script failed|Failed to fetch dynamically imported module/i',
    ];

    /**
     * @param  array{origem: string, mensagem: string, stack?: ?string, componente_stack?: ?string, url?: ?string}  $dados
     */
    public function registrar(array $dados, ?int $tenantId, ?int $userId, ?string $userAgent): ?ErroFrontend
    {
        $mensagem = $this->limpar($dados['mensagem'], 500);
        $stack = isset($dados['stack']) ? $this->limpar($dados['stack'], 4000) : null;

        foreach (self::IGNORAR as $padrao) {
            if (preg_match($padrao, $mensagem) || ($stack && preg_match($padrao, $stack))) {
                return null;
            }
        }

        $fingerprint = hash('sha256', $dados['origem'].'|'.$this->normalizar($mensagem).'|'.$this->primeiroQuadro($stack));
        $agora = now();
        $atributos = [
            'origem' => $dados['origem'],
            'mensagem' => $mensagem,
            'stack' => $stack,
            'componente_stack' => isset($dados['componente_stack']) ? $this->limpar($dados['componente_stack'], 4000) : null,
            'url' => isset($dados['url']) ? Str::limit(strtok($dados['url'], '?#') ?: '/', 300, '') : null,
            'user_agent' => $userAgent ? Str::limit($userAgent, 300, '') : null,
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'ultima_em' => $agora,
        ];

        return DB::transaction(function () use ($fingerprint, $atributos, $agora) {
            $existente = ErroFrontend::where('fingerprint', $fingerprint)->lockForUpdate()->first();

            if ($existente) {
                // Voltou depois de marcado como resolvido: reabre.
                $existente->fill([...$atributos, 'resolvido_em' => null]);
                $existente->ocorrencias++;
                $existente->save();

                return $existente;
            }

            if (ErroFrontend::where('primeira_em', '>=', $agora->copy()->startOfDay())->count() >= self::MAX_NOVOS_POR_DIA) {
                return null;
            }

            return ErroFrontend::create([...$atributos, 'fingerprint' => $fingerprint, 'primeira_em' => $agora, 'ocorrencias' => 1]);
        });
    }

    /** Corta e mascara e-mails e números longos (telefones, documentos). */
    private function limpar(string $texto, int $limite): string
    {
        $texto = preg_replace('/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', '[email]', $texto) ?? $texto;
        $texto = preg_replace('/\+?\d[\d\s().-]{7,}\d/', '[número]', $texto) ?? $texto;

        return Str::limit(trim($texto), $limite, '…');
    }

    /** Agrupa variações só de números/ids: "item 12 não existe" ≈ "item 13 não existe". */
    private function normalizar(string $mensagem): string
    {
        return preg_replace('/\d+/', '0', mb_strtolower($mensagem)) ?? $mensagem;
    }

    /** Primeira linha do stack que aponta para um arquivo, sem hash do build nem linha/coluna. */
    private function primeiroQuadro(?string $stack): string
    {
        foreach (preg_split('/\R/', (string) $stack) as $linha) {
            if (preg_match('#/(?:build/assets/)?([\w.-]+?)(?:-[\w-]{8})?\.(?:js|tsx?)#', $linha, $m)) {
                $funcao = preg_match('/at ([\w$.<>]+) /', $linha, $f) ? $f[1] : '';

                return $funcao.'@'.$m[1];
            }
        }

        return '';
    }
}
