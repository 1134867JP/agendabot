<?php

namespace App\Services\WhatsApp;

/** Resultado de um envio: sucesso, id da mensagem no provedor (quando informado) e erro. */
final class EnvioResultado
{
    public function __construct(
        public readonly bool $sucesso,
        public readonly ?string $idExterno = null,
        public readonly ?string $erro = null,
    ) {}

    public static function ok(?string $idExterno = null): self
    {
        return new self(true, $idExterno);
    }

    public static function falha(string $erro): self
    {
        return new self(false, null, $erro);
    }
}
