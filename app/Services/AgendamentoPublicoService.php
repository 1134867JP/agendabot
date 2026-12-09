<?php

namespace App\Services;

use App\Exceptions\HorarioIndisponivelException;
use App\Jobs\EnviarLembretesJob;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Tenant;
use App\Support\TelefoneBr;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Agendamento feito pelo próprio cliente na página pública do estabelecimento
 * (/{slug}). Os horários livres e as validações são exatamente os do bot
 * (AgendamentoService::buscarHorariosDisponiveis e criarAgendamentoV2); aqui só
 * fica o que é próprio da página: catálogo exibido, cliente pelo telefone,
 * link com token para cancelar/remarcar e a confirmação por WhatsApp.
 */
class AgendamentoPublicoService
{
    public const ORIGEM = 'pagina_publica';

    /** Quantos dias à frente a página mostra (limitado também pela regra do tenant). */
    public const JANELA_DIAS = 14;

    /** Reservas futuras ativas feitas pela página por telefone, contra robôs e trotes. */
    public const MAX_RESERVAS_FUTURAS_POR_TELEFONE = 3;

    private const NOMES_PLACEHOLDER = ['cliente', 'cliente whatsapp', 'você', 'voce', 'you'];

    public function __construct(
        private AgendamentoService $agendamentos,
        private CatalogoServicos $catalogo,
        private OutboundMessageService $outbound,
    ) {}

    public function janelaDias(Tenant $tenant): int
    {
        return max(1, min(self::JANELA_DIAS, (int) $tenant->regrasAgendamentoConfig()['antecedencia_maxima_dias']));
    }

    /**
     * Serviços ativos e profissionais ativos com expediente, com o preço e a
     * duração de cada profissional (mesma regra do CatalogoServicos::montar).
     *
     * @return array{servicos: list<array<string, mixed>>, profissionais: list<array<string, mixed>>}
     */
    public function catalogo(Tenant $tenant): array
    {
        $servicos = $tenant->servicos()->where('ativo', true)->orderBy('nome')->get()->keyBy('id');
        $profissionais = $tenant->profissionais()->where('ativo', true)->whereHas('horarios')->orderBy('nome')->get(['id', 'nome']);
        $pivots = DB::table('profissional_servico')
            ->whereIn('profissional_id', $profissionais->pluck('id'))
            ->get(['profissional_id', 'servico_id', 'valor', 'duracao_minutos'])
            ->groupBy('profissional_id');

        $atendidos = [];
        $listaProfissionais = $profissionais->map(function (Profissional $profissional) use ($servicos, $pivots, &$atendidos): array {
            $vinculos = $pivots->get($profissional->id, collect())->keyBy('servico_id');
            // Sem nenhum serviço vinculado, o profissional faz tudo (mesma regra do catálogo).
            $faz = $vinculos->isEmpty() ? $servicos : $servicos->only($vinculos->keys()->all());

            $itens = $faz->map(function (Servico $servico) use ($vinculos, &$atendidos): array {
                $atendidos[$servico->id] = true;
                $pivot = $vinculos->get($servico->id);

                return [
                    'servico_id' => $servico->id,
                    'valor' => $pivot?->valor !== null ? (float) $pivot->valor : CatalogoServicos::valorFixo($servico),
                    'duracao_minutos' => (int) ($pivot?->duracao_minutos ?: $servico->duracao_minutos ?: 30),
                ];
            })->values()->all();

            return ['id' => $profissional->id, 'nome' => $profissional->nome, 'servicos' => $itens];
        })->filter(fn (array $p) => $p['servicos'] !== [])->values()->all();

        $listaServicos = $servicos->filter(fn (Servico $s) => isset($atendidos[$s->id]))
            ->map(fn (Servico $s): array => [
                'id' => $s->id,
                'nome' => $s->nome,
                'descricao' => $s->descricao,
                'duracao_minutos' => (int) ($s->duracao_minutos ?: 30),
                'valor_min' => $s->valor_min !== null ? (float) $s->valor_min : null,
                'valor_max' => $s->valor_max !== null ? (float) $s->valor_max : null,
            ])->values()->all();

        return ['servicos' => $listaServicos, 'profissionais' => $listaProfissionais];
    }

    /**
     * Dias da janela com os horários livres (união entre os profissionais quando
     * o cliente escolheu "qualquer um"). Nunca diz de quem é um horário ocupado.
     *
     * @param  list<int>  $servicoIds
     * @return list<array{data: string, semana: string, dia: string, mes: string, rotulo: ?string, horarios: list<string>}>
     */
    public function dias(Tenant $tenant, array $servicoIds, ?int $profissionalId): array
    {
        $janela = $this->janelaDias($tenant);
        $livres = $this->agendamentos->buscarHorariosDisponiveis($tenant, $janela, $servicoIds, $profissionalId);

        $porDia = [];
        foreach ($livres as $diasDoProfissional) {
            foreach ($diasDoProfissional as $data => $horas) {
                $porDia[$data] = array_merge($porDia[$data] ?? [], $horas);
            }
        }

        $hoje = Carbon::today($tenant->resolvedTimezone());
        $dias = [];
        for ($i = 0; $i < $janela; $i++) {
            $dia = $hoje->copy()->addDays($i)->locale('pt_BR');
            $chave = $dia->format('Y-m-d');
            $horas = array_values(array_unique($porDia[$chave] ?? []));
            sort($horas);

            $dias[] = [
                'data' => $chave,
                'semana' => Str::ucfirst(rtrim($dia->translatedFormat('D'), '.')),
                'dia' => $dia->format('d'),
                'mes' => rtrim($dia->translatedFormat('M'), '.'),
                'rotulo' => match ($i) {
                    0 => 'Hoje',
                    1 => 'Amanhã',
                    default => null,
                },
                'horarios' => $horas,
            ];
        }

        return $dias;
    }

    /**
     * @param  array{servico_id: int|string, profissional_id?: int|string|null, data: string, hora: string, nome: string, telefone: string}  $dados
     * @return array{agendamento: Agendamento, token: string}
     */
    public function agendar(Tenant $tenant, array $dados): array
    {
        $servicoIds = [(int) $dados['servico_id']];
        $profissionalId = ! empty($dados['profissional_id']) ? (int) $dados['profissional_id'] : null;
        $data = (string) $dados['data'];
        $hora = (string) $dados['hora'];
        $nome = self::limparNome((string) $dados['nome']);
        $telefone = TelefoneBr::normalizar((string) $dados['telefone']);

        $this->verificarLimitePorTelefone($tenant, $telefone);

        $candidatos = $this->profissionaisLivres($tenant, $servicoIds, $profissionalId, $data, $hora);
        $token = Str::random(40);
        $ultimoErro = null;

        foreach ($candidatos as $candidatoId) {
            try {
                $agendamento = DB::transaction(function () use ($tenant, $servicoIds, $candidatoId, $data, $hora, $nome, $telefone, $token): Agendamento {
                    $cliente = $this->resolverCliente($tenant, $telefone, $nome);

                    $agendamento = $this->agendamentos->criarAgendamentoV2($tenant, [
                        'profissional_id' => $candidatoId,
                        'servico_ids' => $servicoIds,
                        'data' => $data,
                        'horario' => $hora,
                        'cliente_id' => $cliente->id,
                        'cliente_nome' => $nome,
                        'cliente_telefone' => $telefone,
                        'origem' => self::ORIGEM,
                    ]);
                    $agendamento->forceFill(['token_publico_hash' => self::hashToken($token)])->save();

                    return $agendamento;
                });

                $this->enviarConfirmacao($agendamento, $token, 'criado');

                return ['agendamento' => $agendamento, 'token' => $token];
            } catch (HorarioIndisponivelException $e) {
                // Outro cliente levou o horário entre a consulta e a gravação: no
                // "qualquer um" tenta o próximo profissional livre.
                $ultimoErro = $e;
            }
        }

        throw $ultimoErro ?? new HorarioIndisponivelException('Esse horário acabou de ser ocupado. Escolha outro, por favor.');
    }

    public function buscarPorToken(Tenant $tenant, string $token): ?Agendamento
    {
        return Agendamento::where('tenant_id', $tenant->id)
            ->where('token_publico_hash', self::hashToken($token))
            ->with(['profissional:id,nome', 'servico:id,nome', 'itensServico', 'tenant'])
            ->first();
    }

    public function podeCancelar(Agendamento $agendamento): bool
    {
        return $this->estaEmAberto($agendamento)
            && (bool) $agendamento->tenant->regrasAgendamentoConfig()['permite_cliente_cancelar'];
    }

    public function podeRemarcar(Agendamento $agendamento): bool
    {
        return $this->estaEmAberto($agendamento)
            && $agendamento->profissional_id !== null
            && $agendamento->tenant->paginaPublicaDisponivel()
            && (bool) $agendamento->tenant->regrasAgendamentoConfig()['permite_cliente_remarcar'];
    }

    public function cancelar(Agendamento $agendamento): void
    {
        if (! $this->podeCancelar($agendamento)) {
            throw new HorarioIndisponivelException('Este agendamento não pode mais ser cancelado por aqui. Fale com o estabelecimento.');
        }

        $this->agendamentos->cancelar($agendamento);
    }

    /** Dias livres para remarcar: mesmos serviços e mesmo profissional do agendamento. */
    public function diasParaRemarcar(Agendamento $agendamento): array
    {
        return $this->dias(
            $agendamento->tenant,
            $this->catalogo->idsDoAgendamento($agendamento),
            (int) $agendamento->profissional_id,
        );
    }

    public function remarcar(Agendamento $agendamento, string $data, string $hora, string $token): Agendamento
    {
        if (! $this->podeRemarcar($agendamento)) {
            throw new HorarioIndisponivelException('Este agendamento não pode mais ser remarcado por aqui. Fale com o estabelecimento.');
        }

        $tenant = $agendamento->tenant;
        $this->profissionaisLivres(
            $tenant,
            $this->catalogo->idsDoAgendamento($agendamento),
            (int) $agendamento->profissional_id,
            $data,
            $hora,
        );

        $novo = $this->agendamentos->reagendar($agendamento, [
            'profissional_id' => $agendamento->profissional_id,
            'data' => $data,
            'hora' => $hora,
        ]);
        // Horário novo: lembrete e pedido de confirmação voltam a valer para ele.
        $novo->update(['lembrete_enviado' => false, 'confirmation_sent_at' => null]);

        $this->enviarConfirmacao($novo, $token, 'remarcado');

        return $novo;
    }

    /** @return array<string, mixed> */
    public function resumo(Agendamento $agendamento): array
    {
        $inicio = EnviarLembretesJob::inicioNoFuso($agendamento)->locale('pt_BR');

        return [
            'cliente_nome' => $agendamento->cliente_nome,
            'servico' => $agendamento->descricaoServicos(),
            'profissional' => $agendamento->profissional?->nome,
            'data' => $inicio->format('Y-m-d'),
            'data_rotulo' => Str::ucfirst($inicio->translatedFormat('l, d \d\e F')),
            'hora' => $inicio->format('H:i'),
            // Em UTC para montar o link do Google Agenda sem depender do fuso do celular.
            'inicio_utc' => $inicio->copy()->utc()->format('Ymd\THis\Z'),
            'fim_utc' => $inicio->copy()->addMinutes(max(1, (int) $agendamento->duracao_minutos))->utc()->format('Ymd\THis\Z'),
            'duracao_minutos' => (int) $agendamento->duracao_minutos,
            'valor_total' => $agendamento->valor_total !== null ? (float) $agendamento->valor_total : null,
            'status' => $agendamento->status,
            'pode_cancelar' => $this->podeCancelar($agendamento),
            'pode_remarcar' => $this->podeRemarcar($agendamento),
        ];
    }

    /**
     * Arquivo .ics do agendamento, para o cliente salvar na agenda do celular
     * (iPhone e a maioria dos Androids abrem direto no app de agenda).
     */
    public function ics(Agendamento $agendamento, string $linkReserva): string
    {
        $inicio = EnviarLembretesJob::inicioNoFuso($agendamento)->utc();
        $fim = $inicio->copy()->addMinutes(max(1, (int) $agendamento->duracao_minutos));
        $tenant = $agendamento->tenant;
        $titulo = trim(($agendamento->descricaoServicos() ?: 'Agendamento').' · '.$tenant->nome);
        $local = implode(', ', array_filter([$tenant->endereco, $tenant->cidade]));
        $descricao = 'Para remarcar ou cancelar: '.$linkReserva;
        $formato = 'Ymd\THis\Z';

        $linhas = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//AgendaBot//Agendamento//PT-BR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:agendamento-'.$agendamento->id.'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'agendabot'),
            'DTSTAMP:'.now()->utc()->format($formato),
            'DTSTART:'.$inicio->format($formato),
            'DTEND:'.$fim->format($formato),
            'SUMMARY:'.self::textoIcs($titulo),
            'DESCRIPTION:'.self::textoIcs($descricao),
            'URL:'.$linkReserva,
        ];
        if ($local !== '') {
            $linhas[] = 'LOCATION:'.self::textoIcs($local);
        }
        $linhas[] = 'STATUS:'.($agendamento->status === 'cancelado' ? 'CANCELLED' : 'CONFIRMED');
        $linhas[] = 'END:VEVENT';
        $linhas[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::dobrarLinhaIcs(...), $linhas))."\r\n";
    }

    private static function textoIcs(string $texto): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $texto);
    }

    /** RFC 5545: linhas de no máximo 75 bytes, continuação começa com espaço. */
    private static function dobrarLinhaIcs(string $linha): string
    {
        if (strlen($linha) <= 75) {
            return $linha;
        }
        $partes = [];
        $atual = '';
        foreach (mb_str_split($linha) as $caractere) {
            $limite = $partes === [] ? 75 : 74;
            if (strlen($atual.$caractere) > $limite) {
                $partes[] = $atual;
                $atual = '';
            }
            $atual .= $caractere;
        }
        $partes[] = $atual;

        return implode("\r\n ", $partes);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function limparNome(string $nome): string
    {
        return Str::of($nome)->squish()->limit(80, '')->toString();
    }

    /**
     * Profissionais que têm o horário livre, pelo mesmo cálculo que o bot usa.
     * No "qualquer um", quem tem menos atendimentos no dia vem primeiro.
     *
     * @param  list<int>  $servicoIds
     * @return list<int>
     */
    private function profissionaisLivres(Tenant $tenant, array $servicoIds, ?int $profissionalId, string $data, string $hora): array
    {
        $tz = $tenant->resolvedTimezone();
        $dia = Carbon::createFromFormat('Y-m-d', $data, $tz)->startOfDay();
        $offset = (int) Carbon::today($tz)->diffInDays($dia, false);
        if ($offset < 0 || $offset >= $this->janelaDias($tenant)) {
            throw new HorarioIndisponivelException('Escolha um dia dentro dos próximos '.$this->janelaDias($tenant).' dias.');
        }

        $livres = $this->agendamentos->buscarHorariosDisponiveis($tenant, $offset + 1, $servicoIds, $profissionalId);
        $candidatos = collect($livres)
            ->filter(fn (array $dias) => in_array($hora, $dias[$data] ?? [], true))
            ->keys()
            ->map(fn ($id) => (int) $id);

        if ($candidatos->isEmpty()) {
            throw new HorarioIndisponivelException('Esse horário não está mais livre. Escolha outro, por favor.');
        }

        if ($candidatos->count() > 1) {
            $ocupacao = Agendamento::whereIn('profissional_id', $candidatos)
                ->whereNotIn('status', ['cancelado'])
                ->whereBetween('data_hora', [$dia->format('Y-m-d 00:00:00'), $dia->format('Y-m-d 23:59:59')])
                ->selectRaw('profissional_id, count(*) as total')
                ->groupBy('profissional_id')
                ->pluck('total', 'profissional_id');

            $candidatos = $candidatos->sortBy(fn (int $id) => [(int) ($ocupacao[$id] ?? 0), $id])->values();
        }

        return $candidatos->all();
    }

    private function verificarLimitePorTelefone(Tenant $tenant, string $telefone): void
    {
        $ativos = Agendamento::where('tenant_id', $tenant->id)
            ->where('origem', self::ORIGEM)
            ->whereIn('cliente_telefone', TelefoneBr::variantes($telefone))
            ->whereNotIn('status', ['cancelado', 'concluido'])
            ->where('data_hora', '>', now())
            ->count();

        if ($ativos >= self::MAX_RESERVAS_FUTURAS_POR_TELEFONE) {
            throw ValidationException::withMessages([
                'telefone' => 'Este WhatsApp já tem '.self::MAX_RESERVAS_FUTURAS_POR_TELEFONE.' horários marcados por aqui. Para marcar mais, fale com o estabelecimento.',
            ]);
        }
    }

    /** Mesmo cliente do WhatsApp quando o telefone bate (com ou sem o nono dígito). */
    private function resolverCliente(Tenant $tenant, string $telefone, string $nome): Cliente
    {
        $clientes = Cliente::where('tenant_id', $tenant->id)
            ->whereIn('telefone', TelefoneBr::variantes($telefone))
            ->get();
        $cliente = $clientes->firstWhere('telefone', $telefone) ?? $clientes->first();

        if (! $cliente) {
            return Cliente::create(['tenant_id' => $tenant->id, 'telefone' => $telefone, 'nome' => $nome]);
        }

        if (self::nomeEhPlaceholder($cliente->nome)) {
            $cliente->update(['nome' => $nome]);
        }

        return $cliente;
    }

    private static function nomeEhPlaceholder(?string $nome): bool
    {
        $limpo = trim((string) $nome);

        return $limpo === ''
            || preg_match('/^\+?[\d\s().-]+$/', $limpo) === 1
            || in_array(mb_strtolower($limpo), self::NOMES_PLACEHOLDER, true);
    }

    /** A confirmação vai pela fila de saída; se falhar, o agendamento continua valendo. */
    private function enviarConfirmacao(Agendamento $agendamento, string $token, string $tipo): void
    {
        $tenant = $agendamento->tenant;

        try {
            if (! $tenant->whatsapp_conectado || ! $tenant->evolution_instance) {
                Log::info('PAGINA_PUBLICA_CONFIRMACAO_SEM_WHATSAPP', ['tenant' => $tenant->id, 'agendamento' => $agendamento->id]);

                return;
            }

            $this->outbound->queue(
                tenant: $tenant,
                telefone: $agendamento->cliente_telefone,
                conteudo: $this->mensagemConfirmacao($agendamento, $token, $tipo),
                purpose: $tipo === 'criado' ? 'public_booking_confirmation' : 'public_booking_rescheduled',
                idempotencyKey: $tipo === 'criado'
                    ? "public-booking-confirmation:{$agendamento->id}"
                    : "public-booking-rescheduled:{$agendamento->id}:".EnviarLembretesJob::inicioNoFuso($agendamento)->format('YmdHi'),
                agendamento: $agendamento,
            );
        } catch (\Throwable $e) {
            Log::warning('PAGINA_PUBLICA_CONFIRMACAO_FALHOU', [
                'tenant' => $tenant->id,
                'agendamento' => $agendamento->id,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    private function mensagemConfirmacao(Agendamento $agendamento, string $token, string $tipo): string
    {
        $resumo = $this->resumo($agendamento);
        $link = route('publico.reserva', ['slug' => $agendamento->tenant->slug, 'token' => $token]);
        $titulo = $tipo === 'criado' ? '✅ *Agendamento confirmado!*' : '🔄 *Agendamento remarcado!*';

        return "{$titulo}\n\n"
            ."Olá, {$resumo['cliente_nome']}! Seu horário em *{$agendamento->tenant->nome}*:\n\n"
            ."📅 *Data:* {$resumo['data_rotulo']}\n"
            ."⏰ *Horário:* {$resumo['hora']}\n"
            .($resumo['servico'] ? "📋 *Serviço:* {$resumo['servico']}\n" : '')
            .($resumo['profissional'] ? "👤 *Com:* {$resumo['profissional']}\n" : '')
            .(($pacote = $agendamento->resumoPacote()) ? "🎟️ {$pacote}\n" : '')
            ."\nPrecisa cancelar ou remarcar? Use este link:\n{$link}\n\n"
            .'_Até lá!_';
    }

    private function estaEmAberto(Agendamento $agendamento): bool
    {
        return ! in_array($agendamento->status, ['cancelado', 'concluido'], true)
            && ! $agendamento->no_show
            && EnviarLembretesJob::inicioNoFuso($agendamento)->isFuture();
    }
}
