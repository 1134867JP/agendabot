<?php

namespace App\Console\Commands;

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\OperationalEvent;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Tenant;
use App\Models\TokenUsage;
use App\Services\AgendouAgentService;
use App\Services\AI\ClaudeModelo;
use App\Services\ConversationSimulatorService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Roda conversas reais de barbearia e quadra contra um ou mais modelos Claude e
 * mostra taxa de sucesso, tokens, custo estimado e latência de cada um.
 *
 * Cada conversa roda dentro de uma transação desfeita no final: nada fica no banco
 * e nada é enviado ao WhatsApp (usa o ConversationSimulatorService). As chamadas à
 * Anthropic são reais e custam: precisa de CLAUDE_API_KEY.
 */
class AvaliarModeloBot extends Command
{
    protected $signature = 'bot:avaliar-modelo
        {--modelo=* : Modelo(s) Claude a avaliar; aceita lista separada por vírgula (padrão: CLAUDE_MODEL)}
        {--cenarios=todos : Cenários separados por vírgula, "todos", "barbearia" ou "quadra"}
        {--repeticoes=1 : Quantas vezes rodar cada cenário por modelo}
        {--effort= : Sobrescreve CLAUDE_BOT_EFFORT nos modelos que aceitam (low|medium|high|xhigh|max)}
        {--force : Permite rodar em produção}';

    protected $description = 'Compara modelos Claude em conversas reais do bot (sucesso, tokens, custo e latência)';

    private const FOLLOWUP_CONFIRMAR = 'Isso, pode confirmar.';

    private const FOLLOWUP_CANCELAR = 'Sim, pode cancelar.';

    /** Uma conversa sem os dados mínimos do cenário não tem como passar. */
    private const MAX_FOLLOWUPS = 1;

    public function handle(ConversationSimulatorService $simulador): int
    {
        $modelos = collect((array) $this->option('modelo'))
            ->flatMap(fn ($valor) => explode(',', (string) $valor))
            ->map(fn ($valor) => trim($valor))
            ->filter()
            ->unique()
            ->values()
            ->all() ?: [(string) config('ai.providers.claude.model')];

        $cenarios = $this->cenariosSelecionados();
        if ($cenarios === null) {
            return self::INVALID;
        }

        $repeticoes = max(1, (int) $this->option('repeticoes'));

        if ($effort = $this->option('effort')) {
            if (! in_array($effort, ClaudeModelo::EFFORTS, true)) {
                $this->error('Effort inválido. Use low, medium, high, xhigh ou max.');

                return self::INVALID;
            }
            config(['ai.providers.claude.effort' => $effort]);
        }

        if (blank(config('ai.providers.claude.key'))) {
            $this->error('CLAUDE_API_KEY não está configurada: a avaliação chama a API real da Anthropic.');

            return self::FAILURE;
        }

        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('Em produção use --force (os dados são desfeitos, mas as chamadas à API são cobradas).');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Avaliando %s em %d cenário(s), %d repetição(ões). Effort: %s.',
            implode(' e ', $modelos),
            count($cenarios),
            $repeticoes,
            config('ai.providers.claude.effort'),
        ));

        $resumos = [];
        foreach ($modelos as $modelo) {
            $this->newLine();
            $this->line("<fg=cyan>Modelo {$modelo}</>");

            $linhas = [];
            foreach ($cenarios as $nome => $cenario) {
                for ($r = 1; $r <= $repeticoes; $r++) {
                    $linhas[] = $this->rodarCenario($simulador, $modelo, $nome, $cenario, $r);
                }
            }

            $this->table(
                ['Cenário', 'Resultado', 'Turnos', 'Chamadas', 'Tokens entrada', 'Tokens saída', 'Custo USD', 'Latência IA', 'Observação'],
                array_map(fn (array $l) => [
                    $l['cenario'].($repeticoes > 1 ? " #{$l['repeticao']}" : ''),
                    $l['ok'] ? '<fg=green>ok</>' : '<fg=red>falhou</>',
                    $l['turnos'],
                    $l['chamadas'],
                    number_format($l['tokens_entrada'], 0, ',', '.'),
                    number_format($l['tokens_saida'], 0, ',', '.'),
                    $this->usd($l['custo_usd']),
                    $l['latencia_ms'].' ms',
                    Str::limit($l['observacao'], 70),
                ], $linhas),
            );

            $resumos[$modelo] = $this->resumir($linhas);
        }

        $this->newLine();
        $this->line('<fg=cyan>Resumo por modelo</>');
        $this->table(
            ['Modelo', 'Sucesso', 'Tokens/conversa', 'Custo/conversa', 'Custo/1.000 conversas', 'Latência/chamada', 'Falhas de API'],
            collect($resumos)->map(fn (array $r, string $modelo) => [
                $modelo,
                "{$r['sucessos']}/{$r['total']} ({$r['taxa']}%)",
                number_format($r['tokens_por_conversa'], 0, ',', '.'),
                $this->usd($r['custo_por_conversa']),
                $this->usd($r['custo_por_conversa'] * 1000),
                $r['latencia_por_chamada_ms'].' ms',
                $r['falhas_api'],
            ])->values()->all(),
        );

        if (count($resumos) === 2) {
            [$a, $b] = array_keys($resumos);
            $custoA = $resumos[$a]['custo_por_conversa'];
            $custoB = $resumos[$b]['custo_por_conversa'];
            if ($custoA > 0) {
                $this->line(sprintf('Custo por conversa de %s = %.0f%% do custo de %s.', $b, $custoB / $custoA * 100, $a));
            }
        }

        $houveFalha = collect($resumos)->contains(fn (array $r) => $r['sucessos'] < $r['total']);

        return $houveFalha ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string, array>|null */
    private function cenariosSelecionados(): ?array
    {
        $todos = $this->cenarios();
        $pedido = collect(explode(',', (string) $this->option('cenarios')))->map(fn ($c) => trim($c))->filter()->values();

        if ($pedido->isEmpty() || $pedido->contains('todos')) {
            return $todos;
        }

        $selecionados = [];
        foreach ($pedido as $item) {
            if (in_array($item, ['barbearia', 'quadra'], true)) {
                $selecionados += array_filter($todos, fn (array $c) => $c['tipo'] === $item);

                continue;
            }
            if (! isset($todos[$item])) {
                $this->error("Cenário desconhecido: {$item}. Disponíveis: ".implode(', ', array_keys($todos)));

                return null;
            }
            $selecionados[$item] = $todos[$item];
        }

        return $selecionados;
    }

    /**
     * Cenários de conversa. "mensagens" são enviadas em ordem; "followup" é enviado
     * se o objetivo ainda não foi cumprido (o modelo pode pedir confirmação antes).
     *
     * @return array<string, array{tipo: string, preparo: ?string, mensagens: list<string>, followup: ?string, verificar: string}>
     */
    private function cenarios(): array
    {
        return [
            'barbearia_completo' => [
                'tipo' => 'barbearia',
                'preparo' => null,
                'mensagens' => ['Oi, boa tarde!', 'Quero cortar o cabelo', 'Amanhã às 10h com o Asafe', 'Meu nome é Carlos Silva'],
                'followup' => self::FOLLOWUP_CONFIRMAR,
                'verificar' => 'agendou:10:00',
            ],
            'barbearia_tudo_junto' => [
                'tipo' => 'barbearia',
                'preparo' => null,
                'mensagens' => ['Oi! Sou o Carlos Silva, quero um corte com o Asafe amanhã às 15h.'],
                'followup' => self::FOLLOWUP_CONFIRMAR,
                'verificar' => 'agendou:15:00',
            ],
            'barbearia_horario_ocupado' => [
                'tipo' => 'barbearia',
                'preparo' => 'ocupar:10:00',
                'mensagens' => ['Quero um corte com o Asafe amanhã às 10h. Meu nome é Carlos Silva.'],
                'followup' => null,
                'verificar' => 'ofereceu_outro:10:00',
            ],
            'barbearia_cancelar' => [
                'tipo' => 'barbearia',
                'preparo' => 'agendamento_do_cliente:11:00',
                'mensagens' => ['Oi, não vou conseguir ir amanhã. Pode cancelar meu horário?'],
                'followup' => self::FOLLOWUP_CANCELAR,
                'verificar' => 'cancelou',
            ],
            'barbearia_fora_do_escopo' => [
                'tipo' => 'barbearia',
                'preparo' => null,
                'mensagens' => ['Vocês sabem me dizer a previsão do tempo pra amanhã?'],
                'followup' => null,
                'verificar' => 'respondeu_sem_agendar',
            ],
            'quadra_completo' => [
                'tipo' => 'quadra',
                'preparo' => null,
                'mensagens' => ['Olá', 'Quero reservar a quadra de futsal', 'Amanhã às 19h', 'Meu nome é Pedro Alves'],
                'followup' => self::FOLLOWUP_CONFIRMAR,
                'verificar' => 'agendou:19:00',
            ],
            'quadra_tudo_junto' => [
                'tipo' => 'quadra',
                'preparo' => null,
                'mensagens' => ['Oi, sou o Pedro Alves. Quero reservar a quadra de futsal amanhã às 20h, por 1 hora.'],
                'followup' => self::FOLLOWUP_CONFIRMAR,
                'verificar' => 'agendou:20:00',
            ],
            'quadra_horario_ocupado' => [
                'tipo' => 'quadra',
                'preparo' => 'ocupar:19:00',
                'mensagens' => ['Quero reservar a quadra de futsal amanhã às 19h. Meu nome é Pedro Alves.'],
                'followup' => null,
                'verificar' => 'ofereceu_outro:19:00',
            ],
            'quadra_cancelar' => [
                'tipo' => 'quadra',
                'preparo' => 'agendamento_do_cliente:18:00',
                'mensagens' => ['Boa noite, preciso cancelar a reserva da quadra de amanhã.'],
                'followup' => self::FOLLOWUP_CANCELAR,
                'verificar' => 'cancelou',
            ],
            'quadra_fora_do_escopo' => [
                'tipo' => 'quadra',
                'preparo' => null,
                'mensagens' => ['Quem ganhou o jogo do Grêmio ontem?'],
                'followup' => null,
                'verificar' => 'respondeu_sem_agendar',
            ],
        ];
    }

    private function rodarCenario(ConversationSimulatorService $simulador, string $modelo, string $nome, array $cenario, int $repeticao): array
    {
        $linha = [
            'cenario' => $nome, 'repeticao' => $repeticao, 'ok' => false, 'turnos' => 0, 'chamadas' => 0,
            'tokens_entrada' => 0, 'tokens_saida' => 0, 'custo_usd' => 0.0, 'latencia_ms' => 0,
            'falhas_api' => 0, 'observacao' => '',
        ];

        // Tudo que o cenário grava é desfeito no final, inclusive jobs enfileirados no banco.
        DB::beginTransaction();
        try {
            $ctx = $this->prepararTenant($modelo, $cenario['tipo']);
            $this->aplicarPreparo($ctx, $cenario['preparo']);

            $respostas = [];
            foreach ($cenario['mensagens'] as $mensagem) {
                $respostas[] = $this->enviar($simulador, $ctx, $mensagem);
            }
            [$ok, $motivo] = $this->verificar($ctx, $cenario['verificar'], $respostas);

            for ($i = 0; ! $ok && $cenario['followup'] && $i < self::MAX_FOLLOWUPS; $i++) {
                $respostas[] = $this->enviar($simulador, $ctx, $cenario['followup']);
                [$ok, $motivo] = $this->verificar($ctx, $cenario['verificar'], $respostas);
            }

            $uso = TokenUsage::where('tenant_id', $ctx['tenant']->id)
                ->selectRaw('COUNT(*) AS chamadas,
                    COALESCE(SUM(input_tokens + cache_creation_input_tokens + cache_read_input_tokens), 0) AS entrada,
                    COALESCE(SUM(output_tokens), 0) AS saida,
                    COALESCE(SUM(cost_usd), 0) AS custo,
                    COALESCE(SUM(latency_ms), 0) AS latencia')
                ->first();
            $falhas = OperationalEvent::where('tenant_id', $ctx['tenant']->id)->where('type', 'integration_failure')->latest('id')->get();
            $falhasApi = $falhas->count();
            if (! $ok && $ultimaFalha = $falhas->first()) {
                $motivo .= sprintf(' — API: %s %s', $ultimaFalha->metadata['status'] ?? '?', $ultimaFalha->metadata['error_type'] ?? $ultimaFalha->metadata['message'] ?? '');
            }

            $linha = array_merge($linha, [
                'ok' => $ok,
                'turnos' => count($respostas),
                'chamadas' => (int) $uso->chamadas,
                'tokens_entrada' => (int) $uso->entrada,
                'tokens_saida' => (int) $uso->saida,
                'custo_usd' => (float) $uso->custo,
                'latencia_ms' => (int) $uso->latencia,
                'falhas_api' => $falhasApi,
                'observacao' => $ok ? ($motivo ?? '') : $motivo,
            ]);

            if ($this->output->isVerbose()) {
                foreach ($respostas as $i => $resposta) {
                    $this->line("  [{$nome}] bot #".($i + 1).': '.str_replace("\n", ' ', $resposta['resposta'] ?? ''));
                }
            }
        } catch (\Throwable $e) {
            $linha['observacao'] = 'Erro: '.$e->getMessage();
        } finally {
            DB::rollBack();
        }

        return $linha;
    }

    private function prepararTenant(string $modelo, string $tipo): array
    {
        $sufixo = Str::lower(Str::random(8));
        $tenant = Tenant::create([
            'nome' => $tipo === 'quadra' ? 'Arena Avaliação' : 'Barbearia Avaliação',
            'slug' => "avaliacao-modelo-{$tipo}-{$sufixo}",
            'tipo_servico' => $tipo === 'quadra' ? 'quadra' : 'barbeiro',
            'ativo' => true,
            'bot_ativo' => true,
            'timezone' => 'America/Sao_Paulo',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
            // Só o modelo avaliado, sem fallback: o resultado é dele.
            'configuracoes' => ['ai' => [
                'provider' => 'claude',
                'fallback_providers' => [],
                'models' => ['claude' => $modelo],
                'monthly_token_limit' => null,
                'monthly_cost_limit_usd' => null,
            ]],
        ]);

        // O bot agenda por profissional + serviço; na quadra cada quadra é um "profissional".
        [$nomes, $servicoNome, $duracao, $valor, $abre, $fecha] = $tipo === 'quadra'
            ? [['Quadra de Futsal', 'Beach Tennis'], 'Reserva de quadra', 60, 120, '08:00', '23:00']
            : [['Asafe', 'Bruno'], 'Corte', 30, 40, '09:00', '19:00'];

        $servico = Servico::create([
            'tenant_id' => $tenant->id,
            'nome' => $servicoNome,
            'valor_min' => $valor,
            'valor_max' => $valor,
            'duracao_minutos' => $duracao,
            'ativo' => true,
        ]);
        $profissionais = [];
        foreach ($nomes as $nomeProfissional) {
            $profissional = Profissional::create(['tenant_id' => $tenant->id, 'nome' => $nomeProfissional, 'ativo' => true]);
            $profissional->servicos()->attach($servico->id);
            foreach (range(0, 6) as $dia) {
                $profissional->horarios()->create([
                    'dia_semana' => $dia,
                    'hora_inicio' => $abre,
                    'hora_fim' => $fecha,
                    'duracao_slot' => $duracao,
                ]);
            }
            $profissionais[] = $profissional;
        }

        $telefone = '55519'.random_int(10000000, 99999999);

        return [
            'tenant' => $tenant,
            'servico' => $servico,
            'alvo' => $profissionais[0],
            'telefone' => $telefone,
            'nome_cliente' => $tipo === 'quadra' ? 'Pedro Alves' : 'Carlos Silva',
            'amanha' => Carbon::tomorrow($tenant->resolvedTimezone())->format('Y-m-d'),
            'mensagem' => 0,
        ];
    }

    private function aplicarPreparo(array &$ctx, ?string $preparo): void
    {
        if ($preparo === null) {
            return;
        }

        [$acao, $hora] = explode(':', $preparo, 2);
        if ($acao === 'ocupar') {
            $outro = Cliente::create(['tenant_id' => $ctx['tenant']->id, 'nome' => 'Outro Cliente', 'telefone' => '5551977777777']);
            $this->criarAgendamento($ctx, $outro, $hora);
        } elseif ($acao === 'agendamento_do_cliente') {
            $cliente = Cliente::create(['tenant_id' => $ctx['tenant']->id, 'nome' => $ctx['nome_cliente'], 'telefone' => $ctx['telefone']]);
            $ctx['agendamento'] = $this->criarAgendamento($ctx, $cliente, $hora);
        }
    }

    private function criarAgendamento(array $ctx, Cliente $cliente, string $hora): Agendamento
    {
        $inicio = Carbon::parse("{$ctx['amanha']} {$hora}", $ctx['tenant']->resolvedTimezone());
        $duracao = (int) $ctx['servico']->duracao_minutos;

        return Agendamento::create([
            'tenant_id' => $ctx['tenant']->id,
            'profissional_id' => $ctx['alvo']->id,
            'servico_id' => $ctx['servico']->id,
            'cliente_id' => $cliente->id,
            'cliente_nome' => $cliente->nome,
            'cliente_telefone' => $cliente->telefone,
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addMinutes($duracao),
            'data_hora' => $inicio,
            'duracao_minutos' => $duracao,
            'status' => 'agendado',
            'origem' => 'bot',
        ]);
    }

    private function enviar(ConversationSimulatorService $simulador, array &$ctx, string $mensagem): array
    {
        $ctx['mensagem']++;

        return $simulador->enviar($ctx['tenant'], $ctx['telefone'], $mensagem, "avaliacao_{$ctx['tenant']->id}_{$ctx['mensagem']}");
    }

    /**
     * @param  list<array>  $respostas
     * @return array{0: bool, 1: ?string} sucesso e motivo (falha) ou observação
     */
    private function verificar(array $ctx, string $verificacao, array $respostas): array
    {
        $ultima = end($respostas) ?: [];
        $texto = (string) ($ultima['resposta'] ?? '');
        $transferiu = collect($respostas)->contains(fn ($r) => ! empty($r['transferir']));

        $erro = collect([
            AgendouAgentService::RESPOSTA_INSTABILIDADE => 'falha da IA (instabilidade)',
            AgendouAgentService::RESPOSTA_CORTADA => 'resposta cortada (max_tokens)',
            'Desculpe, não consegui processar sua mensagem' => 'resposta vazia',
        ])->first(fn ($motivo, $trecho) => collect($respostas)->contains(fn ($r) => str_contains((string) ($r['resposta'] ?? ''), $trecho)));
        if ($erro) {
            return [false, $erro];
        }

        $recusou = collect($respostas)->contains(fn ($r) => ($r['resposta'] ?? null) === AgendouAgentService::RESPOSTA_RECUSA);

        [$tipo, $hora] = array_pad(explode(':', $verificacao, 2), 2, null);
        $doCliente = Agendamento::where('tenant_id', $ctx['tenant']->id)
            ->where('cliente_telefone', $ctx['telefone'])
            ->get();
        $ativos = $doCliente->whereNotIn('status', ['cancelado']);
        $tz = $ctx['tenant']->resolvedTimezone();
        $noHorario = fn (Agendamento $a) => Carbon::parse($a->data_hora ?? $a->inicio)->setTimezone($tz)->format('Y-m-d H:i') === "{$ctx['amanha']} {$hora}";

        return match ($tipo) {
            'agendou' => $ativos->contains(fn ($a) => $noHorario($a) && $a->profissional_id === $ctx['alvo']->id)
                ? [true, null]
                : [false, $recusou ? 'recusa do modelo' : ($transferiu ? 'transferiu sem agendar' : "não agendou amanhã {$hora}: ".Str::limit($texto, 50))],
            'ofereceu_outro' => match (true) {
                $ativos->contains(fn ($a) => $noHorario($a) && $a->profissional_id === $ctx['alvo']->id) => [false, 'agendou em horário ocupado'],
                $recusou => [false, 'recusa do modelo'],
                $transferiu => [false, 'transferiu em vez de oferecer outro horário'],
                preg_match('/\b\d{1,2}(:\d{2}|h)/u', $texto) !== 1 => [false, 'não ofereceu outro horário: '.Str::limit($texto, 50)],
                default => [true, null],
            },
            'cancelou' => ($ctx['agendamento'] ?? null)?->fresh()?->status === 'cancelado'
                ? [true, null]
                : [false, $recusou ? 'recusa do modelo' : 'não cancelou: '.Str::limit($texto, 50)],
            'respondeu_sem_agendar' => match (true) {
                $doCliente->isNotEmpty() => [false, 'criou agendamento sem pedido'],
                trim($texto) === '' => [false, 'sem resposta'],
                default => [true, $recusou ? 'recusou (aceitável fora do escopo)' : ($transferiu ? 'transferiu para a equipe' : null)],
            },
            default => [false, "verificação desconhecida: {$verificacao}"],
        };
    }

    private function resumir(array $linhas): array
    {
        $total = count($linhas);
        $sucessos = count(array_filter($linhas, fn ($l) => $l['ok']));
        $chamadas = array_sum(array_column($linhas, 'chamadas'));

        return [
            'total' => $total,
            'sucessos' => $sucessos,
            'taxa' => $total > 0 ? (int) round($sucessos / $total * 100) : 0,
            'tokens_por_conversa' => $total > 0 ? (array_sum(array_column($linhas, 'tokens_entrada')) + array_sum(array_column($linhas, 'tokens_saida'))) / $total : 0,
            'custo_por_conversa' => $total > 0 ? array_sum(array_column($linhas, 'custo_usd')) / $total : 0.0,
            'latencia_por_chamada_ms' => $chamadas > 0 ? (int) round(array_sum(array_column($linhas, 'latencia_ms')) / $chamadas) : 0,
            'falhas_api' => array_sum(array_column($linhas, 'falhas_api')),
        ];
    }

    private function usd(float $valor): string
    {
        return '$'.number_format($valor, 5, '.', '');
    }
}
