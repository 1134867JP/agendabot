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

    private const COMANDOS_VOLTAR = [
        'voltar', 'voltar a receber', 'quero voltar a receber',
        'voltar a receber lembretes', 'voltar lembretes',
        'reativar', 'reativar lembretes', 'ativar lembretes',
    ];

    /**
     * Detecta confirmação/cancelamento simples quando há agendamento pendente,
     * evitando chamada ao Claude para mensagens triviais.
     * Retorna 'confirmar' | 'cancelar' | null (null = chamar Claude normalmente).
     */
    public function detectarConfirmacao(string $mensagem): ?string
    {
        $msg = mb_strtolower(trim($mensagem), 'UTF-8');

        if (preg_match('/^(sim|s|ok|confirmar?|isso|correto|pode|perfeito|certo|bom|ótimo|ótima|tá|ta|tá bom|ta bom|quero|confirmo)$/u', $msg)) {
            return 'confirmar';
        }

        if (preg_match('/^(n[aã]o?|cancelar?|desistir?|errado|não quero|nao quero|cancela|cancelo|desisto)$/u', $msg)) {
            return 'cancelar';
        }

        return null;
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
