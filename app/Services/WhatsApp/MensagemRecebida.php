<?php

namespace App\Services\WhatsApp;

/** Mensagem de entrada já normalizada, independente do provedor. */
final class MensagemRecebida
{
    public function __construct(
        public readonly string $telefone,
        public readonly string $texto,
        public readonly ?string $idExterno,
        public readonly bool $fromMe,
        /** texto|imagem|audio|video|documento|sticker */
        public readonly string $tipo = 'texto',
        public readonly ?string $pushName = null,
        /** Payload do botão de resposta rápida clicado (ex.: confirm:123), se houver. */
        public readonly ?string $payloadBotao = null,
    ) {}
}
