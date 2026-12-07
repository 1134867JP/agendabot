<?php

namespace App\Support;

/**
 * O mesmo cliente aparece com o telefone em formatos diferentes: com ou sem
 * o 55, com ou sem o nono dígito. Quem precisa achar "a mesma pessoa" no
 * tenant compara contra todas as variantes.
 */
final class Telefone
{
    /**
     * @return list<string>
     */
    public static function variantes(string $telefone): array
    {
        $telefone = preg_replace('/\D/', '', $telefone);
        $variantes = [$telefone];

        if (str_starts_with($telefone, '55') && strlen($telefone) === 13 && $telefone[4] === '9') {
            $variantes[] = substr($telefone, 0, 4).substr($telefone, 5);
        } elseif (str_starts_with($telefone, '55') && strlen($telefone) === 12) {
            $variantes[] = substr($telefone, 0, 4).'9'.substr($telefone, 4);
        } elseif (strlen($telefone) === 11) {
            $variantes[] = '55'.$telefone;
            if ($telefone[2] === '9') {
                $variantes[] = '55'.substr($telefone, 0, 2).substr($telefone, 3);
            }
        } elseif (strlen($telefone) === 10) {
            $variantes[] = '55'.$telefone;
            $variantes[] = '55'.substr($telefone, 0, 2).'9'.substr($telefone, 2);
        }

        return array_values(array_unique(array_filter($variantes)));
    }
}
