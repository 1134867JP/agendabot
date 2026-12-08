<?php

namespace App\Services\WhatsApp;

/** Botão de resposta rápida: `id` é o payload devolvido no webhook (ex.: confirm:123). */
final class BotaoResposta
{
    public function __construct(
        public readonly string $id,
        public readonly string $titulo,
    ) {}
}
