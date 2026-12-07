<?php

namespace App\Services;

use Illuminate\Support\Str;

class IntencaoService
{
    public const SAIR_MENSAGENS_AUTOMATICAS = 'sair';

    public const VOLTAR_MENSAGENS_AUTOMATICAS = 'voltar';

    /**
     * Mensagens que, sozinhas, pedem para parar as mensagens automáticas.
     * Comparadas depois de normalizar (minúsculas, sem acento nem pontuação).
     */
    private const COMANDOS_SAIR = [
        'sair', 'parar', 'pare', 'stop',
        'cancelar lembrete', 'cancelar lembretes', 'cancelar os lembretes',
        'parar lembrete', 'parar lembretes', 'parar os lembretes',
        'nao quero mais lembretes', 'nao quero receber lembretes',
        'sair da lista', 'descadastrar',
    ];

    public const CONFIRMAR = 'confirmar';

    public const CANCELAR = 'cancelar';

    /** Respostas que confirmam presença (já normalizadas: minúsculas, sem acento). */
    private const RESPOSTAS_SIM = [
        'sim', 's', 'ss', 'ok', 'okay', 'oki', 'okk', 'blz', 'beleza', 'yes', 'positivo',
        'confirmo', 'confirmado', 'confirmada', 'confirmadissimo', 'confirmar', 'confirma',
        'pode confirmar', 'pode ser', 'pode', 'pode sim', 'claro', 'claro que sim',
        'com certeza', 'certeza', 'certo', 'certinho', 'combinado', 'fechado', 'isso', 'isso mesmo',
        'ta', 'ta bom', 'ta certo', 'ta otimo', 'tudo certo', 'perfeito', 'otimo', 'show', 'top',
        'vou', 'vou sim', 'irei', 'estarei la', 'estarei ai', 'to dentro', 'estou confirmado',
        'estou confirmada', 'presenca confirmada', 'la estarei',
    ];

    /** Respostas que cancelam o horário (já normalizadas). */
    private const RESPOSTAS_NAO = [
        'nao', 'n', 'nn', 'negativo', 'cancela', 'cancelar', 'cancelo', 'cancelado', 'pode cancelar',
        'quero cancelar', 'preciso cancelar', 'desmarca', 'desmarcar', 'pode desmarcar', 'quero desmarcar',
        'desisto', 'nao vou', 'nao vou mais', 'nao vou poder', 'nao vou poder ir', 'nao vou conseguir',
        'nao vou conseguir ir', 'nao posso', 'nao posso ir', 'nao posso mais', 'nao consigo',
        'nao consigo ir', 'nao da', 'nao da pra ir', 'nao vai dar', 'nao irei', 'nao poderei',
        'nao poderei ir', 'nao confirmo',
    ];

    /** Palavras de cortesia que podem acompanhar a resposta sem torná-la ambígua. */
    private const CORTESIAS = [
        'obrigado', 'obrigada', 'obg', 'brigado', 'brigada', 'valeu', 'vlw', 'grato', 'grata',
        'por favor', 'pfv', 'pf', 'desculpa', 'desculpe', 'foi mal', 'infelizmente', 'abraco', 'abs',
        'oi', 'ola', 'opa', 'bom dia', 'boa tarde', 'boa noite', 'tchau', 'ate la', 'ate mais',
    ];

    private const EMOJIS_SIM = ['👍', '✅', '👌', '✔'];

    private const EMOJIS_NAO = ['👎', '❌', '✖'];

    private const COMANDOS_VOLTAR = [
        'voltar', 'voltar a receber', 'quero voltar a receber',
        'voltar a receber lembretes', 'voltar lembretes',
        'reativar', 'reativar lembretes', 'ativar lembretes',
    ];

    /**
     * Resposta a "Responda SIM para confirmar ou NÃO para cancelar". A mensagem
     * inteira precisa ser só a resposta ("Sim, confirmo!", "não vou poder,
     * desculpa", "👍"). Qualquer outra coisa ("sim, mas posso ir às 16h?",
     * "não sei") é ambígua e devolve null: segue para o bot.
     * Retorna self::CONFIRMAR | self::CANCELAR | null.
     */
    public function detectarConfirmacao(string $mensagem): ?string
    {
        $texto = preg_replace('/[\x{1F3FB}-\x{1F3FF}\x{FE0F}]/u', '', $mensagem) ?? $mensagem;
        $texto = str_replace(self::EMOJIS_SIM, ' sim ', $texto);
        $texto = str_replace(self::EMOJIS_NAO, ' nao ', $texto);
        $texto = Str::lower(Str::ascii($texto));
        $palavras = preg_split('/\s+/', trim(preg_replace('/[^a-z0-9]+/', ' ', $texto)), -1, PREG_SPLIT_NO_EMPTY);

        // "siiim", "simmm", "naaao", "okkk"
        $palavras = array_map(fn (string $p) => match (true) {
            (bool) preg_match('/^s+i+m+$/', $p) => 'sim',
            (bool) preg_match('/^n+a+o+$/', $p) => 'nao',
            (bool) preg_match('/^o+k+$/', $p) => 'ok',
            default => $p,
        }, $palavras);

        if ($palavras === []) {
            return null;
        }

        return match (true) {
            $this->soContem($palavras, self::RESPOSTAS_SIM) => self::CONFIRMAR,
            $this->soContem($palavras, self::RESPOSTAS_NAO) => self::CANCELAR,
            default => null,
        };
    }

    /**
     * A mensagem é formada só por respostas da lista (pelo menos uma) e por
     * palavras de cortesia ("obrigado", "por favor"…), sem mais nada.
     *
     * @param  list<string>  $palavras
     * @param  list<string>  $respostas
     */
    private function soContem(array $palavras, array $respostas): bool
    {
        $frases = array_merge(
            array_map(fn (string $f) => [explode(' ', $f), true], $respostas),
            array_map(fn (string $f) => [explode(' ', $f), false], self::CORTESIAS),
        );
        // Frases mais longas primeiro: "nao vou poder" antes de "nao".
        usort($frases, fn ($a, $b) => count($b[0]) <=> count($a[0]));

        $achouResposta = false;
        $i = 0;
        $total = count($palavras);
        while ($i < $total) {
            foreach ($frases as [$frase, $ehResposta]) {
                if (array_slice($palavras, $i, count($frase)) === $frase) {
                    $i += count($frase);
                    $achouResposta = $achouResposta || $ehResposta;

                    continue 2;
                }
            }

            return false;
        }

        return $achouResposta;
    }

    /**
     * SAIR/VOLTAR das mensagens automáticas. Só a mensagem inteira conta como
     * comando ("Sair.", " SAIR! "): frases como "posso sair mais cedo?" seguem
     * para o bot normalmente.
     * Retorna self::SAIR_MENSAGENS_AUTOMATICAS | self::VOLTAR_MENSAGENS_AUTOMATICAS | null.
     */
    public function detectarPreferenciaMensagens(string $mensagem): ?string
    {
        $msg = Str::lower(Str::ascii($mensagem));
        $msg = trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', $msg)));

        return match (true) {
            in_array($msg, self::COMANDOS_SAIR, true) => self::SAIR_MENSAGENS_AUTOMATICAS,
            in_array($msg, self::COMANDOS_VOLTAR, true) => self::VOLTAR_MENSAGENS_AUTOMATICAS,
            default => null,
        };
    }
}
