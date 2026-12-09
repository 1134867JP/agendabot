<?php

namespace App\Services\Push;

/** O que aparece na notificação do aparelho. */
final class NotificacaoPush
{
    public function __construct(
        public readonly string $titulo,
        public readonly string $corpo,
        public readonly string $url,
        /** Notificações com a mesma tag se substituem em vez de empilhar. */
        public readonly ?string $tag = null,
    ) {}

    public function toArray(): array
    {
        return [
            'title' => $this->titulo,
            'body' => $this->corpo,
            'url' => $this->url,
            'tag' => $this->tag,
        ];
    }

    public static function fromArray(array $dados): self
    {
        return new self($dados['title'], $dados['body'], $dados['url'], $dados['tag'] ?? null);
    }
}
