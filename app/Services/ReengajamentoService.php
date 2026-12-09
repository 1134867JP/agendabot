<?php

namespace App\Services;

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\OutboundMessage;
use App\Models\Tenant;
use App\Support\TenantAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Clientes que sumiram: vieram, mas não voltam há X dias e não têm nada
 * marcado. O convite para voltar sai pelo WhatsApp no máximo uma vez por
 * ausência, respeita quem respondeu SAIR e tem limite diário por
 * estabelecimento (para o número não ser marcado como spam).
 */
class ReengajamentoService
{
    public const LIMITE_DIARIO = 25;

    /** Depois disso a pessoa provavelmente não é mais cliente: não insiste. */
    public const DIAS_MAXIMOS_ALEM_DO_PRAZO = 120;

    public const TEXTO_PADRAO = 'Oi, {nome}! Sentimos sua falta aqui na {estabelecimento} 😊 Quer marcar um horário? É só responder esta mensagem.';

    public const RODAPE_SAIR = 'Para não receber mais mensagens assim, responda SAIR.';

    public function __construct(private OutboundMessageService $outboundMessages) {}

    /** Expressão do horário do atendimento (data_hora no modelo novo, inicio no legado). */
    private const HORARIO = 'COALESCE(agendamentos.data_hora, agendamentos.inicio)';

    /**
     * Clientes sumidos com a coluna `ultima_visita`, mais recentes primeiro.
     * Respeita o escopo do profissional logado, como o resto do painel.
     */
    public function sumidos(Tenant $tenant, ?int $dias = null): Builder
    {
        $dias ??= $tenant->reengajamentoConfig()['dias'];
        $agora = now();

        $ultimaVisita = Agendamento::query()
            ->selectRaw('MAX('.self::HORARIO.')')
            ->whereColumn('agendamentos.cliente_id', 'clientes.id')
            ->whereIn('status', ['concluido', 'confirmado', 'agendado'])
            ->where(fn ($q) => $q->where('no_show', false)->orWhereNull('no_show'))
            ->whereRaw(self::HORARIO.' < ?', [$agora]);

        $base = TenantAccess::scopeClientes($tenant->clientes(), $tenant)
            ->getQuery()
            ->select('clientes.*')
            ->selectSub($ultimaVisita, 'ultima_visita')
            ->selectSub(Agendamento::query()->selectRaw('COUNT(*)')->whereColumn('agendamentos.cliente_id', 'clientes.id'), 'agendamentos_count')
            ->where('clientes.nome', '!=', 'Cliente anonimizado')
            ->whereNotExists(fn ($q) => $q->from('agendamentos')
                ->whereColumn('agendamentos.cliente_id', 'clientes.id')
                ->whereIn('agendamentos.status', ['agendado', 'confirmado'])
                ->whereRaw(self::HORARIO.' >= ?', [$agora]));

        return Cliente::query()
            ->fromSub($base, 'clientes')
            ->whereNotNull('ultima_visita')
            ->where('ultima_visita', '<=', $agora->copy()->subDays($dias))
            ->orderByDesc('ultima_visita');
    }

    /**
     * Quem deve receber o convite hoje: sumido há [dias, dias + 120], ainda
     * não convidado desde a última visita e aceitando mensagens automáticas.
     */
    public function candidatos(Tenant $tenant): Builder
    {
        $dias = $tenant->reengajamentoConfig()['dias'];

        return $this->sumidos($tenant, $dias)
            ->where('ultima_visita', '>=', now()->subDays($dias + self::DIAS_MAXIMOS_ALEM_DO_PRAZO))
            ->whereNull('mensagens_automaticas_desativadas_em')
            ->where(fn ($q) => $q->whereNull('reengajamento_enviado_em')
                ->orWhereColumn('reengajamento_enviado_em', '<', 'ultima_visita'));
    }

    /** Convida os candidatos do dia. Devolve quantos convites entraram na fila. */
    public function convidarDoDia(Tenant $tenant): int
    {
        $enviados = 0;
        foreach ($this->candidatos($tenant)->limit(self::LIMITE_DIARIO)->get() as $cliente) {
            if ($this->convidar($tenant, $cliente)) {
                $enviados++;
            }
        }

        return $enviados;
    }

    /** Enfileira o convite para um cliente. False quando ele não aceita mensagens automáticas. */
    public function convidar(Tenant $tenant, Cliente $cliente): bool
    {
        $ultimaVisita = $cliente->getAttribute('ultima_visita');
        $chave = 'reengagement:'.$cliente->id.':'.($ultimaVisita ? Carbon::parse($ultimaVisita)->toDateString() : now()->toDateString());

        $outbound = $this->outboundMessages->queue(
            tenant: $tenant,
            telefone: $cliente->telefone,
            conteudo: self::montarMensagem($tenant, $cliente->nome),
            purpose: 'reengagement',
            idempotencyKey: $chave,
        );

        if (! $outbound || $outbound->status === OutboundMessage::STATUS_SKIPPED) {
            return false;
        }

        Cliente::whereKey($cliente->id)->update(['reengajamento_enviado_em' => now()]);

        return true;
    }

    public static function montarMensagem(Tenant $tenant, ?string $nomeCliente, ?string $texto = null): string
    {
        $texto ??= $tenant->reengajamentoConfig()['texto'] ?? self::TEXTO_PADRAO;
        $primeiroNome = trim(explode(' ', trim((string) $nomeCliente))[0] ?? '');
        if ($primeiroNome === '' || in_array(mb_strtolower($primeiroNome), ['cliente'], true)) {
            $primeiroNome = 'tudo bem';
        }

        $corpo = strtr($texto, [
            '{nome}' => $primeiroNome,
            '{estabelecimento}' => $tenant->nome,
        ]);

        return trim($corpo)."\n\n".self::RODAPE_SAIR;
    }
}
