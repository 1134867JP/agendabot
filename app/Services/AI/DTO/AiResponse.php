<?php

namespace App\Services\AI\DTO;

final readonly class AiResponse
{
    public function __construct(
        public string $provider,
        public string $model,
        public array $content,
        public ?string $stopReason,
        public array $usage,
        public float $costUsd,
        public int $latencyMs,
        public ?string $requestId = null,
    ) {}

    /**
     * Texto da resposta: junta os blocos "text" na ordem. Modelos com raciocínio
     * ligado podem começar com blocos "thinking", então nunca leia content[0].
     */
    public function texto(): string
    {
        return collect($this->content)
            ->filter(fn ($block) => is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null))
            ->pluck('text')
            ->filter(fn (string $texto) => trim($texto) !== '')
            ->join("\n\n");
    }
}
