<?php

namespace App\Support;

/**
 * Leitura única de config/plans.php: preço mensal, preço anual, taxa por
 * agendamento feito pelo bot e o texto que as telas públicas mostram.
 *
 * Página de preços, onboarding, renovação, Asaas e cobrança mensal da taxa
 * usam só esta classe, para que o número exibido seja o número cobrado.
 */
class PlanoCatalogo
{
    /** Plano dado a um estabelecimento novo ou com plano desconhecido. */
    public const PADRAO = 'starter';

    /** No ciclo anual o dono paga 10 mensalidades e usa por 12 meses. */
    public const MESES_PAGOS_NO_ANUAL = 10;

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys((array) config('plans', []));
    }

    public static function existe(?string $plano): bool
    {
        return $plano !== null && in_array($plano, self::slugs(), true);
    }

    public static function valorMensal(string $plano): float
    {
        return round((float) config("plans.{$plano}.valor", 0), 2);
    }

    public static function valorAnual(string $plano): float
    {
        return round(self::valorMensal($plano) * self::MESES_PAGOS_NO_ANUAL, 2);
    }

    public static function taxaAgendamentoBot(string $plano): float
    {
        return round(max(0, (float) config("plans.{$plano}.taxa_agendamento_bot", 0)), 2);
    }

    public static function diasTrial(): int
    {
        return max(0, (int) config('services.trial_days', 14));
    }

    public static function algumPlanoTemTaxa(): bool
    {
        foreach (self::slugs() as $plano) {
            if (self::taxaAgendamentoBot($plano) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Atributos que acompanham a escolha de um plano: o estabelecimento passa a
     * pagar a taxa vigente do plano por agendamento feito pelo bot.
     *
     * @return array{plano: string, taxa_agendamento_bot: float}
     */
    public static function atributosDoPlano(string $plano): array
    {
        return [
            'plano' => $plano,
            'taxa_agendamento_bot' => self::taxaAgendamentoBot($plano),
        ];
    }

    public static function formatarReais(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    /**
     * Dados prontos para as telas (preços, onboarding e renovação).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function publico(): array
    {
        $planos = [];

        foreach (self::slugs() as $slug) {
            $config = (array) config("plans.{$slug}");
            $taxa = self::taxaAgendamentoBot($slug);
            $valor = self::valorMensal($slug);

            $planos[$slug] = [
                'nome' => (string) ($config['nome'] ?? ucfirst($slug)),
                'descricao' => (string) ($config['descricao'] ?? ''),
                'destaque' => (bool) ($config['destaque'] ?? false),
                'valor' => $valor,
                'valor_anual' => self::valorAnual($slug),
                'economia_anual' => round($valor * 12 - self::valorAnual($slug), 2),
                'taxa_agendamento_bot' => $taxa,
                'profissionais' => self::inteiroOuNulo($config['profissionais'] ?? null),
                'limite_bot_mes' => self::inteiroOuNulo($config['limite_bot_mes'] ?? null),
                'features' => self::features($config),
                'nao_inclui' => array_values((array) ($config['nao_inclui'] ?? [])),
            ];
        }

        return $planos;
    }

    /** @return list<string> */
    private static function features(array $config): array
    {
        $profissionais = self::inteiroOuNulo($config['profissionais'] ?? null);
        $retencao = self::inteiroOuNulo($config['retencao_mensagens_dias'] ?? null);

        // Limite do bot e taxa ficam fora da lista: as telas mostram esses dois
        // números em destaque a partir de limite_bot_mes e taxa_agendamento_bot.
        $itens = [
            $profissionais === null ? 'Profissionais ilimitados' : "Até {$profissionais} profissionais",
            ...array_values((array) ($config['features'] ?? [])),
            $retencao === null ? 'Histórico completo' : "Histórico de {$retencao} dias",
        ];

        return array_values(array_unique($itens));
    }

    private static function inteiroOuNulo(mixed $valor): ?int
    {
        return is_numeric($valor) ? (int) $valor : null;
    }
}
