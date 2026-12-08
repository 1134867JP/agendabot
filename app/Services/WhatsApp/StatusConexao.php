<?php

namespace App\Services\WhatsApp;

final class StatusConexao
{
    public const CONECTADO = 'conectado';

    public const CONECTANDO = 'conectando';

    public const DESCONECTADO = 'desconectado';

    public const DESCONHECIDO = 'desconhecido';

    public function __construct(
        public readonly string $estado,
        public readonly ?string $brutoDoProvedor = null,
    ) {}

    public function conectado(): bool
    {
        return $this->estado === self::CONECTADO;
    }
}
