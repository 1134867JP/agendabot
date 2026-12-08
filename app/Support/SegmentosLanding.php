<?php

namespace App\Support;

/**
 * Páginas de venda por ramo (/para/{segmento}). O texto mora no front
 * (Pages/Segmento.tsx); aqui fica só o que o servidor precisa saber: quais
 * endereços existem e qual tipo de negócio vem marcado no cadastro.
 */
final class SegmentosLanding
{
    public const LISTA = [
        'clinicas' => ['tipo_servico' => 'clinica'],
        'barbearias' => ['tipo_servico' => 'barbeiro'],
        'esteticas' => ['tipo_servico' => 'estetica'],
        'quadras' => ['tipo_servico' => 'quadra'],
    ];

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::LISTA);
    }

    /** @return array{tipo_servico: string}|null */
    public static function encontrar(string $segmento): ?array
    {
        return self::LISTA[$segmento] ?? null;
    }
}
