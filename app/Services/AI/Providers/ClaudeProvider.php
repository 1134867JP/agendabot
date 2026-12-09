<?php

namespace App\Services\AI\Providers;

use App\Services\AI\ClaudeModelo;
use App\Services\AI\Contracts\AiProviderInterface;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\DTO\AiResponse;
use App\Services\AI\Exceptions\AiProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ClaudeProvider implements AiProviderInterface
{
    public function name(): string
    {
        return 'claude';
    }

    public function configured(): bool
    {
        return filled(config('ai.providers.claude.key'));
    }

    public function chat(AiRequest $request): AiResponse
    {
        $startedAt = hrtime(true);

        try {
            $response = Http::timeout((int) config('ai.timeout_seconds', 30))
                ->withHeaders([
                    'x-api-key' => config('ai.providers.claude.key'),
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                ])
                ->post(
                    rtrim((string) config('ai.providers.claude.base_url'), '/').'/v1/messages',
                    $this->montarPayload($request->payload, $request->model),
                );
        } catch (ConnectionException $e) {
            throw new AiProviderException($e->getMessage(), $this->name(), fallbackAllowed: true);
        }

        if (! $response->successful()) {
            throw new AiProviderException(
                (string) ($response->json('error.message') ?: 'Falha na API da Anthropic.'),
                $this->name(),
                $response->status(),
                $response->json('error.type'),
                in_array($response->status(), config('ai.fallback_statuses', []), true),
            );
        }

        $stopReason = $response->json('stop_reason');
        $content = $response->json('content');
        $usage = [
            'input_tokens' => (int) $response->json('usage.input_tokens', 0),
            'output_tokens' => (int) $response->json('usage.output_tokens', 0),
            'cache_creation_input_tokens' => (int) $response->json('usage.cache_creation_input_tokens', 0),
            'cache_read_input_tokens' => (int) $response->json('usage.cache_read_input_tokens', 0),
        ];
        $latencyMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);
        $requestId = $response->header('request-id') ?: null;

        // Recusa dos classificadores de segurança: HTTP 200, content vazio (ou parcial,
        // que deve ser descartado). Não é erro de infraestrutura: devolvemos sem conteúdo
        // para o bot responder com uma mensagem amigável, e o uso entra na conta.
        if ($stopReason === 'refusal') {
            Log::channel('jobs')->warning('AI_CLAUDE_REFUSAL', [
                'model' => $request->model,
                'category' => $response->json('stop_details.category'),
                'request_id' => $requestId,
            ]);

            return new AiResponse($this->name(), $request->model, [], 'refusal', $usage, 0, $latencyMs, $requestId);
        }

        $temConteudoUtil = is_array($content) && collect($content)->contains(
            fn ($block) => is_array($block) && in_array($block['type'] ?? null, ['text', 'tool_use'], true)
        );

        if ($stopReason === 'max_tokens') {
            // O raciocínio conta no max_tokens: a resposta pode parar antes do texto.
            Log::channel('jobs')->warning('AI_CLAUDE_MAX_TOKENS', [
                'model' => $request->model,
                'output_tokens' => $usage['output_tokens'],
                'tem_texto_ou_ferramenta' => $temConteudoUtil,
                'request_id' => $requestId,
            ]);
        } elseif (! $temConteudoUtil) {
            // Vazio, ou só blocos "thinking" sem texto nem ferramenta.
            throw new AiProviderException(
                'Resposta vazia ou inválida da API Anthropic.',
                $this->name(),
                errorType: 'invalid_response',
                fallbackAllowed: true,
            );
        }

        return new AiResponse(
            provider: $this->name(),
            model: $request->model,
            content: is_array($content) ? $content : [],
            stopReason: $stopReason,
            usage: $usage,
            costUsd: 0,
            latencyMs: $latencyMs,
            requestId: $requestId,
        );
    }

    /**
     * Ajusta o payload ao que o modelo aceita (ver ClaudeModelo e config/ai.php):
     * o mesmo código do bot funciona tanto no modelo antigo quanto no novo.
     */
    public function montarPayload(array $payload, string $model): array
    {
        $perfil = ClaudeModelo::para($model);
        $payload['model'] = $model;
        if (is_array($payload['messages'] ?? null)) {
            $payload['messages'] = array_map(self::inputDeFerramentaComoObjeto(...), $payload['messages']);
        }
        // Recusas não têm fallback no servidor para os modelos novos; o bot trata a recusa.
        unset($payload['fallbacks']);

        if (! $perfil->aceitaSampling) {
            unset($payload['temperature'], $payload['top_p'], $payload['top_k']);
        }

        $thinking = $payload['thinking'] ?? null;
        if ($perfil->raciocinioAdaptativo) {
            // budget_tokens é recusado: o quanto pensar passa a ser decidido pelo effort.
            if (is_array($thinking) && (($thinking['type'] ?? null) === 'enabled' || isset($thinking['budget_tokens']))) {
                $payload['thinking'] = ['type' => 'adaptive'];
            }
            $payload['max_tokens'] = max(
                (int) ($payload['max_tokens'] ?? 1024),
                (int) config('ai.providers.claude.max_tokens_com_raciocinio', 4096),
            );
        } elseif (is_array($thinking) && ($thinking['type'] ?? null) === 'adaptive') {
            unset($payload['thinking']);
        }

        if (! $perfil->aceitaPrefill) {
            $messages = $payload['messages'] ?? [];
            while (count($messages) > 1 && (end($messages)['role'] ?? null) === 'assistant') {
                array_pop($messages);
            }
            if (count($messages) !== count($payload['messages'] ?? [])) {
                Log::channel('jobs')->warning('AI_CLAUDE_PREFILL_REMOVIDO', ['model' => $model]);
                $payload['messages'] = $messages;
            }
        }

        $outputConfig = is_array($payload['output_config'] ?? null) ? $payload['output_config'] : [];
        if ($effort = $perfil->effort()) {
            $outputConfig['effort'] ??= $effort;
        } else {
            unset($outputConfig['effort']);
        }
        if ($outputConfig === []) {
            unset($payload['output_config']);
        } else {
            $payload['output_config'] = $outputConfig;
        }

        return $payload;
    }

    /**
     * Ferramenta sem parâmetros (cancelar, confirmar, listar) volta da API com
     * "input": {}. Decodificado pelo PHP, isso vira [] e seria reenviado como
     * lista, que a API recusa (400) na chamada seguinte do mesmo turno: o
     * cliente recebia "Tive uma instabilidade" logo depois de cancelar.
     */
    private static function inputDeFerramentaComoObjeto(mixed $mensagem): mixed
    {
        if (! is_array($mensagem) || ($mensagem['role'] ?? null) !== 'assistant' || ! is_array($mensagem['content'] ?? null)) {
            return $mensagem;
        }

        $mensagem['content'] = array_map(function (mixed $bloco) {
            if (is_array($bloco) && in_array($bloco['type'] ?? null, ['tool_use', 'server_tool_use'], true)
                && (! array_key_exists('input', $bloco) || $bloco['input'] === [])) {
                $bloco['input'] = new \stdClass;
            }

            return $bloco;
        }, $mensagem['content']);

        return $mensagem;
    }
}
