<?php

namespace App\Support;

/**
 * Telefone brasileiro como o resto do sistema guarda: só dígitos, com o 55 na
 * frente (mesma regra do cadastro de cliente no painel). As variantes cobrem o
 * nono dígito, que o WhatsApp às vezes manda e às vezes não.
 */
final class TelefoneBr
{
    public static function normalizar(string $telefone): string
    {
        $digitos = preg_replace('/\D+/', '', $telefone) ?? '';

        return str_starts_with($digitos, '55') && strlen($digitos) >= 12
            ? $digitos
            : '55'.$digitos;
    }

    /** Celular (9 + 8 dígitos) ou fixo (8 dígitos começando em 2–8), com DDD válido. */
    public static function valido(string $normalizado): bool
    {
        return preg_match('/^55[1-9][1-9](9\d{8}|[2-8]\d{7})$/', $normalizado) === 1;
    }

    /** @return list<string> mesmas variantes usadas pela sincronização do WhatsApp. */
    public static function variantes(string $telefone): array
    {
        $telefone = preg_replace('/\D/', '', $telefone) ?? '';
        $variantes = [$telefone];

        if (str_starts_with($telefone, '55') && strlen($telefone) === 13 && $telefone[4] === '9') {
            $variantes[] = substr($telefone, 0, 4).substr($telefone, 5);
        } elseif (str_starts_with($telefone, '55') && strlen($telefone) === 12) {
            $variantes[] = substr($telefone, 0, 4).'9'.substr($telefone, 4);
        }

        return array_values(array_unique(array_filter($variantes)));
    }
}
