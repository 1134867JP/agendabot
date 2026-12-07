<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;

/**
 * Lista fechada dos provedores de IA aceitos pelo sistema (LGPD): somente o Claude
 * (Anthropic, plano pago, que não usa os dados enviados para treinar modelos).
 *
 * Nomes vindos do .env ou de tenants.configuracoes.ai que não estejam aqui (por
 * exemplo valores antigos de provedores de plano gratuito já removidos) são
 * descartados, nunca chamados.
 */
class ProvedoresPermitidos
{
    public const PADRAO = 'claude';

    public const PERMITIDOS = [self::PADRAO];

    /** @var array<string, true> */
    private static array $avisados = [];

    public static function permitido(mixed $provider): bool
    {
        return is_string($provider) && in_array($provider, self::PERMITIDOS, true);
    }

    /** Devolve um provedor permitido: o informado ou, se desconhecido/vazio, o Claude. */
    public static function principal(mixed $provider): string
    {
        if (self::permitido($provider)) {
            return $provider;
        }

        self::avisar($provider);

        return self::PADRAO;
    }

    /**
     * Mantém só os provedores permitidos, sem repetição.
     *
     * @param  iterable<mixed>  $providers
     * @return list<string>
     */
    public static function filtrar(iterable $providers): array
    {
        $validos = [];

        foreach ($providers as $provider) {
            if (self::permitido($provider)) {
                $validos[$provider] = $provider;
            } elseif (filled($provider)) {
                self::avisar($provider);
            }
        }

        return array_values($validos);
    }

    /** Registra o aviso uma única vez por nome e por processo, para não inundar o log. */
    private static function avisar(mixed $provider): void
    {
        if (! is_string($provider) || trim($provider) === '' || isset(self::$avisados[$provider])) {
            return;
        }

        self::$avisados[$provider] = true;
        Log::warning('AI_PROVIDER_REMOVIDO_IGNORADO', [
            'provider' => $provider,
            'usando' => self::PADRAO,
        ]);
    }

    public static function esquecerAvisos(): void
    {
        self::$avisados = [];
    }
}
