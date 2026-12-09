<?php

namespace App\Services;

use App\Exceptions\HorarioIndisponivelException;
use App\Jobs\SyncGoogleCalendarJob;
use App\Models\Agendamento;
use App\Models\BloqueioAgenda;
use App\Models\Cliente;
use App\Models\OperationalEvent;
use App\Models\Profissional;
use App\Models\Recurso;
use App\Models\Servico;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class AgendamentoService
{
    /** Primeira chave do advisory lock por profissional (a segunda é o id dele). */
    private const LOCK_AGENDA_PROFISSIONAL = 7301;

    public function __construct(
        private CatalogoServicos $catalogo,
        private PacoteService $pacotes,
    ) {}

    /**
     * Serializa as gravações na agenda de um profissional até o fim da transação:
     * duas reservas simultâneas (bot, painel, página pública) no mesmo horário não
     * passam juntas pela checagem de conflito.
     */
    private function travarAgendaDoProfissional(int $profissionalId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(?, ?)', [self::LOCK_AGENDA_PROFISSIONAL, $profissionalId]);
    }

    /**
     * Criação manual pelo painel (atendente). Suporta tanto `recurso_id` (tenants tipo
     * quadra/personalizado, sem conceito de expediente) quanto `profissional_id` (com
     * expediente). Aplica as mesmas regras de antecedência/buffer usadas pelo bot.
     */
    public function criar(Tenant $tenant, array $dados): Agendamento
    {
        return DB::transaction(function () use ($tenant, $dados) {
            // O tenant da sessão/serviço é a única fonte de verdade.
            $dados['tenant_id'] = $tenant->id;
            $regras = $tenant->regrasAgendamentoConfig();
            $tz = $tenant->resolvedTimezone();
            $buffer = (int) $regras['buffer_entre_agendamentos_minutos'];

            $inicio = Carbon::parse($dados['inicio'], $tz);
            $fim = Carbon::parse($dados['fim'], $tz);

            // Ocorrências futuras de um horário fixo: o dono já combinou com o
            // cliente, então o limite de antecedência máxima não se aplica.
            $ignorarAntecedenciaMaxima = (bool) ($dados['_ignorar_antecedencia_maxima'] ?? false);
            unset($dados['_ignorar_antecedencia_maxima']);

            $this->validarAntecedencia($inicio, $regras, $tz, $ignorarAntecedenciaMaxima);

            if (! empty($dados['recurso_id'])) {
                Recurso::where('id', $dados['recurso_id'])->where('tenant_id', $tenant->id)->firstOrFail();
                $this->validarConflitoRecurso((int) $dados['recurso_id'], $inicio, $fim, $buffer);
            }
            if (! empty($dados['profissional_id'])) {
                $profissional = Profissional::where('id', $dados['profissional_id'])
                    ->where('tenant_id', $tenant->id)
                    ->where('ativo', true)
                    ->firstOrFail();
                $this->travarAgendaDoProfissional($profissional->id);

                if (! empty($dados['servico_id'])) {
                    Servico::where('id', $dados['servico_id'])
                        ->where('tenant_id', $tenant->id)
                        ->firstOrFail();
                }
                $this->validarExpediente($profissional, $inicio, $fim, $tz);
                $this->validarConflitoProfissional((int) $dados['profissional_id'], $inicio, $fim, $buffer);
            }

            $montagem = $dados['montagem'] ?? null;
            unset($dados['montagem']);

            $agendamento = Agendamento::create($dados);
            if ($montagem && $montagem['itens'] !== []) {
                $this->catalogo->gravarItens($agendamento, $montagem);
            }
            $this->pacotes->usarSessaoSeHouver($agendamento);
            OperationalEvent::record($tenant->id, 'appointment_created', [
                'value' => $agendamento->valor_total,
                'metadata' => ['origin' => $agendamento->origem ?? 'manual'],
            ]);
            SyncGoogleCalendarJob::dispatch($agendamento)->onQueue('sync')->afterCommit();

            return $agendamento;
        });
    }

    /**
     * Atualização manual pelo painel (atendente). Mesma lógica de validação de `criar()`,
     * ignorando o próprio agendamento na checagem de conflito.
     */
    public function atualizar(Agendamento $agendamento, array $dados): Agendamento
    {
        return DB::transaction(function () use ($agendamento, $dados) {
            $tenant = $agendamento->tenant;
            $regras = $tenant->regrasAgendamentoConfig();
            $tz = $tenant->resolvedTimezone();
            $buffer = (int) $regras['buffer_entre_agendamentos_minutos'];

            $recursoId = $dados['recurso_id'] ?? $agendamento->recurso_id;
            $profissionalId = $dados['profissional_id'] ?? $agendamento->profissional_id;

            $inicio = Carbon::parse($dados['inicio'], $tz);
            $fim = Carbon::parse($dados['fim'], $tz);

            $this->validarAntecedencia($inicio, $regras, $tz);

            $updateData = [
                'cliente_nome' => $dados['cliente_nome'],
                'cliente_telefone' => $dados['cliente_telefone'],
                'inicio' => $inicio,
                'fim' => $fim,
                'data_hora' => $inicio,
                'duracao_minutos' => (int) $inicio->diffInMinutes($fim),
                'observacoes' => $dados['observacoes'] ?? null,
                'status' => $dados['status'] ?? $agendamento->status,
            ];

            if ($recursoId) {
                $recurso = Recurso::where('id', $recursoId)->where('tenant_id', $tenant->id)->firstOrFail();
                $this->validarConflitoRecurso($recursoId, $inicio, $fim, $buffer, ignorarAgendamentoId: $agendamento->id);
                $updateData['recurso_id'] = $recurso->id;
                $updateData['valor_total'] = $recurso->valor_hora
                    ? $recurso->valor_hora * $inicio->diffInMinutes($fim) / 60
                    : null;
            }
            if ($profissionalId) {
                $profissional = Profissional::where('id', $profissionalId)->where('tenant_id', $tenant->id)->firstOrFail();
                $this->validarExpediente($profissional, $inicio, $fim, $tz);
                $this->validarConflitoProfissional($profissionalId, $inicio, $fim, $buffer, ignorarAgendamentoId: $agendamento->id);
            }

            $agendamento->update($updateData);

            return $agendamento->fresh();
        });
    }

    public function cancelar(Agendamento $agendamento): void
    {
        if ($agendamento->status === 'cancelado') {
            return; // Mantém o momento do primeiro cancelamento.
        }

        $agendamento->update(['status' => 'cancelado', 'cancelado_em' => now()]);
    }

    /**
     * O profissional está livre em [inicio, fim)? Mesmas regras de conflito e
     * bloqueio usadas ao criar (serve para decidir se um horário cancelado
     * ainda pode ser oferecido).
     */
    public function profissionalLivre(Tenant $tenant, int $profissionalId, Carbon $inicio, Carbon $fim): bool
    {
        $buffer = (int) $tenant->regrasAgendamentoConfig()['buffer_entre_agendamentos_minutos'];

        try {
            $this->validarConflitoProfissional($profissionalId, $inicio, $fim, $buffer);
        } catch (HorarioIndisponivelException) {
            return false;
        }

        return true;
    }

    private function validarAntecedencia(Carbon $inicio, array $regras, string $tz, bool $ignorarMaxima = false): void
    {
        $antecedenciaMinima = Carbon::now($tz)->addMinutes($regras['antecedencia_minima_minutos']);
        if ($inicio->lt($antecedenciaMinima)) {
            throw new HorarioIndisponivelException(
                $regras['antecedencia_minima_minutos'] > 0
                    ? "É preciso agendar com pelo menos {$regras['antecedencia_minima_minutos']} minutos de antecedência."
                    : 'Não é possível agendar para datas passadas.'
            );
        }

        $antecedenciaMaxima = Carbon::now($tz)->addDays($regras['antecedencia_maxima_dias']);
        if (! $ignorarMaxima && $inicio->gt($antecedenciaMaxima)) {
            throw new HorarioIndisponivelException(
                "Só é possível agendar com até {$regras['antecedencia_maxima_dias']} dias de antecedência."
            );
        }
    }

    /**
     * Data e hora informadas pela IA, no fuso do estabelecimento. Aceita os formatos
     * que os modelos costumam mandar ("2026-10-15", "2026-10-15T15:00:00", "15/10/2026",
     * "15/10"; "15:00", "15:00:00", "9:30", "15h", "15h30"). Formato irreconhecível vira
     * InvalidArgumentException com o formato esperado, para o modelo corrigir.
     */
    private function dataHoraLocal(string $data, string $horario, string $tz): Carbon
    {
        $data = trim($data);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $data, $m)) {
            [$ano, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})(?:\/(\d{2}|\d{4}))?$/', $data, $m)) {
            [$dia, $mes] = [(int) $m[1], (int) $m[2]];
            $ano = isset($m[3]) ? (int) $m[3] : null;
            if ($ano !== null && $ano < 100) {
                $ano += 2000;
            }
            if ($ano === null) {
                // Sem ano: a próxima ocorrência dessa data.
                $hoje = Carbon::today($tz);
                $ano = $hoje->year;
                if (checkdate($mes, $dia, $ano) && Carbon::create($ano, $mes, $dia, 0, 0, 0, $tz)->lt($hoje)) {
                    $ano++;
                }
            }
        } else {
            throw new \InvalidArgumentException("Data inválida ({$data}). Use o formato AAAA-MM-DD.");
        }

        if (! checkdate($mes, $dia, $ano)) {
            throw new \InvalidArgumentException("Data inexistente ({$data}). Use o formato AAAA-MM-DD.");
        }

        if (! preg_match('/^(\d{1,2})(?:\s*[:hH]\s*(\d{2})?)?(?::\d{2})?$/', trim($horario), $h)
            || (int) $h[1] > 23 || (int) ($h[2] ?? 0) > 59) {
            throw new \InvalidArgumentException("Horário inválido ({$horario}). Use o formato HH:MM.");
        }

        return Carbon::create($ano, $mes, $dia, (int) $h[1], (int) ($h[2] ?? 0), 0, $tz);
    }

    private function validarExpediente(Profissional $profissional, Carbon $inicio, Carbon $fim, string $tz): void
    {
        $diaSemana = (int) $inicio->format('N');
        if ($diaSemana === 7) {
            $diaSemana = 0;
        }
        $horarioDia = $profissional->horarios()->where('dia_semana', $diaSemana)->first();
        if (! $horarioDia) {
            throw new HorarioIndisponivelException(
                "{$profissional->nome} não atende neste dia. Escolha outro dia disponível."
            );
        }
        $expedienteInicio = Carbon::createFromFormat('Y-m-d H:i:s', $inicio->format('Y-m-d').' '.$horarioDia->hora_inicio, $tz);
        $expedienteFim = Carbon::createFromFormat('Y-m-d H:i:s', $inicio->format('Y-m-d').' '.$horarioDia->hora_fim, $tz);
        if ($inicio->lt($expedienteInicio) || $fim->gt($expedienteFim)) {
            $abertura = substr($horarioDia->hora_inicio, 0, 5);
            $fechamento = substr($horarioDia->hora_fim, 0, 5);
            throw new HorarioIndisponivelException(
                "{$profissional->nome} atende neste dia das {$abertura} às {$fechamento}. Escolha um horário dentro desse período."
            );
        }
        $intervalo = $horarioDia->intervaloNoDia($inicio, $tz);
        if ($intervalo && $inicio->lt($intervalo[1]) && $fim->gt($intervalo[0])) {
            throw new HorarioIndisponivelException(
                "{$profissional->nome} está em intervalo das {$intervalo[0]->format('H:i')} às {$intervalo[1]->format('H:i')}. Escolha outro horário."
            );
        }
    }

    /**
     * Range overlap com buffer: detecta qualquer agendamento existente do mesmo profissional
     * que se sobreponha ao slot [inicio, fim), com uma folga configurável antes/depois.
     */
    private function validarConflitoProfissional(int $profissionalId, Carbon $inicio, Carbon $fim, int $buffer, ?int $ignorarAgendamentoId = null): void
    {
        $query = Agendamento::where('profissional_id', $profissionalId)
            ->whereNotIn('status', ['cancelado'])
            ->where('data_hora', '<', $fim->copy()->addMinutes($buffer))
            ->whereRaw("(data_hora + (duracao_minutos * INTERVAL '1 minute') + (? * INTERVAL '1 minute')) > ?", [$buffer, $inicio]);

        if ($ignorarAgendamentoId) {
            $query->where('id', '!=', $ignorarAgendamentoId);
        }

        if ($query->exists()) {
            throw new HorarioIndisponivelException('Horário não disponível.');
        }

        if (BloqueioAgenda::where('profissional_id', $profissionalId)
            ->where('inicio', '<', $fim)
            ->where('fim', '>', $inicio)
            ->exists()) {
            throw new HorarioIndisponivelException('Este horário está bloqueado na agenda.');
        }
    }

    /**
     * Mesma lógica de `validarConflitoProfissional`, para o caminho legado `recurso_id`
     * (sem conceito de expediente), que já guarda `inicio`/`fim` diretamente.
     */
    private function validarConflitoRecurso(int $recursoId, Carbon $inicio, Carbon $fim, int $buffer, ?int $ignorarAgendamentoId = null): void
    {
        $query = Agendamento::where('recurso_id', $recursoId)
            ->where('status', '!=', 'cancelado')
            ->where('inicio', '<', $fim->copy()->addMinutes($buffer))
            ->whereRaw("(fim + (? * INTERVAL '1 minute')) > ?", [$buffer, $inicio]);

        if ($ignorarAgendamentoId) {
            $query->where('id', '!=', $ignorarAgendamentoId);
        }

        if ($query->exists()) {
            throw new HorarioIndisponivelException('Horário não disponível.');
        }

        if (BloqueioAgenda::where('recurso_id', $recursoId)
            ->where('inicio', '<', $fim)
            ->where('fim', '>', $inicio)
            ->exists()) {
            throw new HorarioIndisponivelException('Este horário está bloqueado na agenda.');
        }
    }

    public function reagendar(Agendamento $agendamento, array $dados): Agendamento
    {
        return DB::transaction(function () use ($agendamento, $dados) {
            if ((int) $agendamento->tenant_id !== (int) ($agendamento->tenant?->id)) {
                throw new AccessDeniedHttpException('Agendamento fora do tenant atual.');
            }

            $profissionalId = (int) ($dados['profissional_id'] ?? $agendamento->profissional_id);
            $profissional = Profissional::where('id', $profissionalId)
                ->where('tenant_id', $agendamento->tenant_id)
                ->where('ativo', true)
                ->firstOrFail();
            $this->travarAgendaDoProfissional($profissionalId);

            // Mantém os serviços do agendamento, a menos que o cliente troque.
            $servicoIds = $this->catalogo->normalizarIds((array) ($dados['servico_ids'] ?? $dados['servico_id'] ?? []))
                ?: $this->catalogo->idsDoAgendamento($agendamento);
            $montagem = null;
            if ($servicoIds !== []) {
                $this->catalogo->validarProfissionalFaz($profissional, $servicoIds);
                $montagem = $this->catalogo->montar($agendamento->tenant, $servicoIds, $profissional);
            }

            $tz = $agendamento->tenant->resolvedTimezone();
            $inicio = $this->dataHoraLocal((string) $dados['data'], (string) $dados['hora'], $tz);
            $duracao = $montagem['duracao_minutos'] ?? $agendamento->duracao_minutos ?? 30;
            $fim = $inicio->copy()->addMinutes($duracao);

            if ($inicio->isPast()) {
                throw new HorarioIndisponivelException('Não é possível reagendar para datas passadas.');
            }

            $this->validarExpediente($profissional, $inicio, $fim, $tz);
            $buffer = (int) $agendamento->tenant->regrasAgendamentoConfig()['buffer_entre_agendamentos_minutos'];
            $this->validarConflitoProfissional(
                $profissionalId,
                $inicio,
                $fim,
                $buffer,
                ignorarAgendamentoId: $agendamento->id,
            );

            $agendamento->update([
                'profissional_id' => $profissionalId,
                'servico_id' => $servicoIds[0] ?? $agendamento->servico_id,
                'data_hora' => $inicio,
                'inicio' => $inicio,
                'fim' => $fim,
                'duracao_minutos' => $duracao,
                'valor_total' => $montagem ? $montagem['valor_total'] : $agendamento->valor_total,
            ]);
            if ($montagem) {
                $this->catalogo->gravarItens($agendamento, $montagem);
            }

            return $agendamento->fresh();
        });
    }

    /**
     * Horários livres por profissional. Com $servicoIds, considera só quem faz
     * todos os serviços e a duração total do atendimento para cada um.
     *
     * @return array<int, array<string, list<string>>>
     */
    /**
     * @param  int  $pularDias  Começa a busca N dias depois de hoje (ex.: o cliente pediu
     *                          uma data além da janela padrão). A antecedência máxima vale
     *                          sobre o dia final, não sobre o tamanho da janela.
     */
    public function buscarHorariosDisponiveis(Tenant $tenant, int $dias = 7, array $servicoIds = [], ?int $profissionalId = null, int $pularDias = 0): array
    {
        $regras = $tenant->regrasAgendamentoConfig();
        $pularDias = max(0, $pularDias);
        $dias = min($pularDias + $dias, $regras['antecedencia_maxima_dias']);
        $buffer = (int) $regras['buffer_entre_agendamentos_minutos'];
        $servicoIds = $this->catalogo->normalizarIds($servicoIds);

        $profissionais = $tenant->profissionais()->where('ativo', true)
            ->when($profissionalId, fn ($q, $id) => $q->whereKey($id))
            ->with('horarios')->get();
        $resultado = [];

        $tz = $tenant->resolvedTimezone();
        $antecedenciaMinima = Carbon::now($tz)->addMinutes($regras['antecedencia_minima_minutos']);

        foreach ($profissionais as $profissional) {
            $duracao = null;
            if ($servicoIds !== []) {
                if ($this->catalogo->naoAtendidos($profissional, $servicoIds)->isNotEmpty()) {
                    continue;
                }
                $duracao = $this->catalogo->montar($tenant, $servicoIds, $profissional)['duracao_minutos'];
            }

            $resultado[$profissional->id] = [];

            for ($i = $pularDias; $i < $dias; $i++) {
                $data = Carbon::today($tz)->addDays($i);
                $slots = $profissional->slotsDisponiveis($data, $duracao, $buffer);
                $disponiveis = collect($slots)
                    ->where('disponivel', true)
                    ->pluck('hora')
                    ->filter(fn ($hora) => Carbon::createFromFormat('Y-m-d H:i', "{$data->format('Y-m-d')} {$hora}", $tz)->gte($antecedenciaMinima))
                    ->values()
                    ->all();

                if (! empty($disponiveis)) {
                    $resultado[$profissional->id][$data->format('Y-m-d')] = $disponiveis;
                }
            }
        }

        return $resultado;
    }

    public function criarAgendamentoV2(Tenant $tenant, array $dados): Agendamento
    {
        // Validar campos obrigatórios antes de entrar na transação
        if (empty($dados['data']) || empty($dados['horario'])) {
            throw new \InvalidArgumentException('Data e horário são obrigatórios.');
        }
        if (empty($dados['profissional_id'])) {
            throw new \InvalidArgumentException('Profissional é obrigatório.');
        }
        if (empty($dados['cliente_nome'])) {
            throw new \InvalidArgumentException('Nome do cliente é obrigatório.');
        }
        if (empty($dados['cliente_telefone'])) {
            throw new \InvalidArgumentException('Telefone do cliente é obrigatório.');
        }

        return DB::transaction(function () use ($tenant, $dados) {
            $regras = $tenant->regrasAgendamentoConfig();

            $profissionalId = (int) $dados['profissional_id'];

            // Tenant isolation: garantir que o profissional pertence ao tenant e está ativo
            $profissional = Profissional::where('id', $profissionalId)
                ->where('tenant_id', $tenant->id)
                ->where('ativo', true)
                ->firstOrFail();
            $this->travarAgendaDoProfissional($profissionalId);

            // Um ou mais serviços (combo). O catálogo garante que pertencem ao
            // tenant e aplica preço/duração do profissional escolhido.
            $servicoIds = $this->catalogo->normalizarIds((array) ($dados['servico_ids'] ?? $dados['servico_id'] ?? []));
            $montagem = null;
            if ($servicoIds !== []) {
                $this->catalogo->validarProfissionalFaz($profissional, $servicoIds);
                $montagem = $this->catalogo->montar($tenant, $servicoIds, $profissional);
            }

            if (! empty($dados['cliente_id'])) {
                Cliente::where('id', $dados['cliente_id'])
                    ->where('tenant_id', $tenant->id)
                    ->firstOrFail();
            }
            $duracao = $montagem['duracao_minutos'] ?? $dados['duracao_minutos'] ?? 30;

            // Timezone explícito para garantir que "10:00" seja interpretado como horário local
            $tz = $tenant->resolvedTimezone();
            $inicio = $this->dataHoraLocal((string) $dados['data'], (string) $dados['horario'], $tz);
            $fim = $inicio->copy()->addMinutes($duracao);

            $this->validarAntecedencia($inicio, $regras, $tz);
            $this->validarExpediente($profissional, $inicio, $fim, $tz);

            $buffer = (int) $regras['buffer_entre_agendamentos_minutos'];
            $this->validarConflitoProfissional($profissionalId, $inicio, $fim, $buffer);

            $agendamento = Agendamento::create([
                'tenant_id' => $tenant->id,
                'cliente_id' => $dados['cliente_id'],
                'cliente_nome' => $dados['cliente_nome'],
                'cliente_telefone' => $dados['cliente_telefone'],
                'profissional_id' => $profissional->id,
                'servico_id' => $servicoIds[0] ?? null,
                'data_hora' => $inicio,
                'inicio' => $inicio,
                'fim' => $fim,
                'duracao_minutos' => $duracao,
                'valor_total' => $montagem['valor_total'] ?? null,
                'status' => 'agendado',
                'opcao_extra' => $dados['opcao_extra'] ?? null,
                'observacoes' => $dados['observacoes'] ?? null,
                'origem' => $dados['origem'] ?? 'bot',
            ]);
            if ($montagem) {
                $this->catalogo->gravarItens($agendamento, $montagem);
            }
            $this->pacotes->usarSessaoSeHouver($agendamento);

            OperationalEvent::record($tenant->id, 'appointment_created', [
                'value' => $agendamento->valor_total,
                'metadata' => ['origin' => $agendamento->origem ?? 'bot'],
            ]);
            SyncGoogleCalendarJob::dispatch($agendamento)->onQueue('sync')->afterCommit();

            Log::channel('db')->info('AGENDAMENTO_INSERT', [
                'id' => $agendamento->id,
                'tenant_id' => $tenant->id,
                'origin' => $agendamento->origem,
                'profissional_id' => $agendamento->profissional_id,
                'servico_id' => $agendamento->servico_id,
                'data_hora_brt' => $inicio->toDateTimeString(),
                'data_hora_utc' => $inicio->utc()->toDateTimeString(),
                'duracao_minutos' => $duracao,
                'status' => 'agendado',
                'origem' => $agendamento->origem,
            ]);

            return $agendamento;
        });
    }
}
