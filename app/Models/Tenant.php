<?php

namespace App\Models;

use App\Services\AI\ProvedoresPermitidos;
use App\Support\PlanoCatalogo;
use App\Support\SlugsReservados;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Tenant extends Model
{
    protected $fillable = [
        'nome', 'slug', 'tipo_servico', 'tipo_servico_personalizado',
        'telefone_whatsapp', 'evolution_instance', 'whatsapp_conectado', 'whatsapp_provider',
        'configuracoes', 'ativo',
        'subscription_status', 'trial_ends_at', 'subscription_ends_at',
        'asaas_customer_id', 'asaas_subscription_id', 'plano', 'taxa_agendamento_bot', 'isento_cobranca',
        // v2
        'ramo_negocio', 'descricao_negocio', 'cidade', 'timezone', 'endereco',
        'horarios_funcionamento', 'nome_agente', 'tom_voz', 'instrucoes_extras', 'bot_saudacao', 'bot_ativo',
        'webhook_token', 'webhook_token_rotated_at',
        // triagem / horário de atendimento
        'modo_bot', 'horario_atendimento', 'mensagem_fora_horario',
    ];

    protected $hidden = [
        'webhook_token',
        'meta_access_token',
        'asaas_customer_id',
        'asaas_subscription_id',
    ];

    protected $casts = [
        'configuracoes' => 'array',
        'horario_atendimento' => 'array',
        'whatsapp_conectado' => 'boolean',
        'ativo' => 'boolean',
        'bot_ativo' => 'boolean',
        'isento_cobranca' => 'boolean',
        'taxa_agendamento_bot' => 'decimal:2',
        'trial_ends_at' => 'datetime',
        'subscription_ends_at' => 'datetime',
        'webhook_token_rotated_at' => 'datetime',
        'meta_access_token' => 'encrypted',
    ];

    /** Credenciais da Cloud API completas (token, phone_number_id)? */
    public function temCredenciaisMeta(): bool
    {
        return filled($this->meta_phone_number_id) && filled($this->meta_access_token);
    }

    /** Dias da semana no índice 0=Dom .. 6=Sáb usado por horario_atendimento. */
    public const DIAS_SEMANA = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

    /** Tipos de estabelecimento aceitos (fonte única para validação). */
    public const TIPOS_SERVICO = ['barbeiro', 'quadra', 'estetica', 'clinica', 'studio', 'personalizado'];

    /** Tons de voz aceitos para o bot. */
    public const TONS_VOZ = ['formal', 'semiformal', 'descontraido'];

    public const TIMEZONES = [
        'America/Noronha',
        'America/Sao_Paulo',
        'America/Cuiaba',
        'America/Manaus',
        'America/Rio_Branco',
    ];

    protected static function booted(): void
    {
        // O slug é o endereço da página pública (/{slug}): nunca pode coincidir
        // com uma rota do sistema, venha de onde vier a criação ou a edição.
        static::saving(function (Tenant $tenant): void {
            if ($tenant->isDirty('slug') && SlugsReservados::contem($tenant->slug)) {
                throw ValidationException::withMessages([
                    'slug' => 'Este endereço é reservado pelo sistema. Escolha outro.',
                ]);
            }
        });

        // Todo estabelecimento nasce com um plano do catálogo e com a taxa
        // por agendamento desse plano (config/plans.php é a fonte).
        static::creating(function (Tenant $tenant): void {
            if (! PlanoCatalogo::existe($tenant->plano)) {
                $tenant->plano = PlanoCatalogo::PADRAO;
            }

            if ($tenant->taxa_agendamento_bot === null) {
                $tenant->taxa_agendamento_bot = PlanoCatalogo::taxaAgendamentoBot($tenant->plano);
            }
        });
    }

    /**
     * Slug novo para um estabelecimento: nome em minúsculas, sem acentos, com um
     * sufixo aleatório curto (o mesmo nome pode existir em várias cidades).
     * Nunca devolve um slug reservado nem um já usado.
     */
    public static function gerarSlug(string $nome, int $tamanhoSufixo = 6): string
    {
        $base = Str::limit(Str::slug($nome), 60, '') ?: 'estabelecimento';
        $base = trim($base, '-') ?: 'estabelecimento';

        do {
            $slug = $base.'-'.Str::lower(Str::random($tamanhoSufixo));
        } while (SlugsReservados::contem($slug) || static::where('slug', $slug)->exists());

        return $slug;
    }

    /**
     * Mesma regra do middleware CheckSubscription, sem alterar o tenant: isento,
     * trial dentro do prazo, assinatura ativa ou vencida há no máximo 3 dias.
     */
    public function assinaturaPermiteAtendimento(): bool
    {
        if ($this->isento_cobranca) {
            return true;
        }

        return match ($this->subscription_status) {
            'trial' => ! $this->trial_ends_at || now()->lte($this->trial_ends_at),
            'active' => true,
            'past_due' => $this->subscription_ends_at !== null
                && (int) max(0, now()->diffInDays($this->subscription_ends_at, false) * -1) <= 3,
            default => false,
        };
    }

    /**
     * A página pública só agenda para estabelecimento ativo, com assinatura em dia,
     * no modo agendamento (não triagem) e com agenda por profissional.
     */
    public function paginaPublicaDisponivel(): bool
    {
        return $this->ativo
            && $this->assinaturaPermiteAtendimento()
            && ($this->modo_bot ?? 'agendamento') === 'agendamento'
            && $this->agendaUsaProfissionais();
    }

    public function resolvedTimezone(): string
    {
        $timezone = $this->attributes['timezone'] ?? null;

        return in_array($timezone, self::TIMEZONES, true)
            ? $timezone
            : 'America/Sao_Paulo';
    }

    public function recursos(): HasMany
    {
        return $this->hasMany(Recurso::class);
    }

    public function agendamentos(): HasMany
    {
        return $this->hasMany(Agendamento::class);
    }

    public function conversas(): HasMany
    {
        return $this->hasMany(Conversa::class);
    }

    public function outboundMessages(): HasMany
    {
        return $this->hasMany(OutboundMessage::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_users')
            ->withPivot('papel', 'ativo')->withTimestamps();
    }

    public function cobrancasBot(): HasMany
    {
        return $this->hasMany(CobrancaBot::class);
    }

    // v2
    public function profissionais(): HasMany
    {
        return $this->hasMany(Profissional::class);
    }

    public function servicos(): HasMany
    {
        return $this->hasMany(Servico::class);
    }

    public function opcoes_extras(): HasMany
    {
        return $this->hasMany(OpcaoExtra::class);
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    public function bloqueiosAgenda(): HasMany
    {
        return $this->hasMany(BloqueioAgenda::class);
    }

    /**
     * O motor de agenda é único, mas cada negócio usa uma linguagem e uma
     * combinação diferente de disponibilidade. A configuração fica no tenant
     * para que o produto não dependa de papéis ou segmentos fixos.
     */
    public function agendaConfig(): array
    {
        $defaultMode = match ($this->tipo_servico) {
            'quadra' => 'recurso',
            'clinica', 'personalizado' => 'combinada',
            default => 'profissional',
        };
        $defaults = match ($this->tipo_servico) {
            'quadra' => ['recurso' => 'Quadra', 'recursos' => 'Quadras'],
            'clinica' => ['recurso' => 'Sala', 'recursos' => 'Salas'],
            default => ['recurso' => 'Recurso', 'recursos' => 'Recursos'],
        };
        $configuracoes = is_array($this->configuracoes) ? $this->configuracoes : [];
        $agenda = is_array($configuracoes['agenda'] ?? null) ? $configuracoes['agenda'] : [];
        $mode = $agenda['modo'] ?? $defaultMode;

        return [
            'modo' => in_array($mode, ['profissional', 'recurso', 'combinada'], true) ? $mode : $defaultMode,
            'profissional' => $agenda['rotulo_profissional'] ?? 'Profissional',
            'profissionais' => $agenda['rotulo_profissionais'] ?? 'Profissionais',
            'recurso' => $agenda['rotulo_recurso'] ?? $defaults['recurso'],
            'recursos' => $agenda['rotulo_recursos'] ?? $defaults['recursos'],
        ];
    }

    public function agendaUsaProfissionais(): bool
    {
        return in_array($this->agendaConfig()['modo'], ['profissional', 'combinada'], true);
    }

    public function agendaUsaRecursos(): bool
    {
        return in_array($this->agendaConfig()['modo'], ['recurso', 'combinada'], true);
    }

    public function agendaUsaApenasRecursos(): bool
    {
        return $this->agendaConfig()['modo'] === 'recurso';
    }

    public function limiteProfissionais(): ?int
    {
        $limite = config("plans.{$this->plano}.profissionais");

        return is_numeric($limite) ? (int) $limite : null;
    }

    public function possuiRelatoriosAvancados(): bool
    {
        return $this->isento_cobranca || (bool) config("plans.{$this->plano}.relatorios_avancados", false);
    }

    public function retencaoMensagensDias(): ?int
    {
        $dias = config("plans.{$this->plano}.retencao_mensagens_dias");

        return is_numeric($dias) ? (int) $dias : null;
    }

    /**
     * Regras de handoff automático bot→humano, com defaults equivalentes ao comportamento
     * atual (sem nenhuma palavra-chave configurada = nenhum handoff automático por triagem).
     */
    public function triagemConfig(): array
    {
        return array_merge([
            'palavras_chave_humano' => [],
            'max_tentativas_sem_entender' => 2,
            'transferir_fora_do_horario' => false,
            'mensagem_transferencia' => null,
        ], $this->configuracoes['triagem'] ?? []);
    }

    /**
     * Regras gerais de agendamento (antecedência, buffer, cancelamento), com defaults
     * permissivos equivalentes ao comportamento atual.
     */
    /**
     * Carteira Asaas do próprio estabelecimento. O sinal PIX é cobrado com
     * split de 100% para ela: o dinheiro do cliente nunca fica na plataforma.
     */
    public function asaasWalletId(): ?string
    {
        $wallet = trim((string) (($this->configuracoes ?? [])['asaas_wallet_id'] ?? ''));

        return $wallet !== '' ? $wallet : null;
    }

    /**
     * Quantas horas antes do atendimento o lembrete sai. Barbearia marca muito
     * para o mesmo dia, então o padrão é 2h; os demais ramos mantêm 24h.
     */
    /**
     * Convite automático para quem não volta há algum tempo. Desligado por
     * padrão: o dono escolhe ligar. Prazo padrão: 30 dias na barbearia, 45 nos demais.
     *
     * @return array{ativo: bool, dias: int, texto: ?string}
     */
    public function reengajamentoConfig(): array
    {
        $cfg = $this->configuracoes ?? [];
        $dias = (int) ($cfg['reengajamento_dias'] ?? 0);

        return [
            'ativo' => (bool) ($cfg['reengajamento_ativo'] ?? false),
            'dias' => $dias > 0 ? $dias : ($this->tipo_servico === 'barbeiro' ? 30 : 45),
            'texto' => filled($cfg['reengajamento_texto'] ?? null) ? (string) $cfg['reengajamento_texto'] : null,
        ];
    }

    /**
     * Pedido de nota depois do atendimento. Desligado por padrão. Com link do
     * Google, quem dá nota 4 ou 5 recebe o convite para avaliar lá também.
     *
     * @return array{ativo: bool, link_google: ?string}
     */
    public function avaliacaoConfig(): array
    {
        $cfg = $this->configuracoes ?? [];

        return [
            'ativo' => (bool) ($cfg['avaliacao_ativa'] ?? false),
            'link_google' => filled($cfg['avaliacao_link_google'] ?? null) ? (string) $cfg['avaliacao_link_google'] : null,
        ];
    }

    public function lembreteHorasAntes(): int
    {
        $horas = (int) (($this->configuracoes ?? [])['lembrete_horas_antes'] ?? 0);

        return $horas > 0 ? $horas : ($this->tipo_servico === 'barbeiro' ? 2 : 24);
    }

    /**
     * Pedido de confirmação 36–48h antes. Desligado por padrão na barbearia,
     * onde o lembrete curto já cumpre esse papel e duas mensagens incomodam.
     */
    public function confirmacaoAntecipadaAtiva(): bool
    {
        $valor = ($this->configuracoes ?? [])['confirmacao_antecipada'] ?? null;

        return $valor === null ? $this->tipo_servico !== 'barbeiro' : (bool) $valor;
    }

    /**
     * Com quantas horas de antecedência um cancelamento ainda é "no prazo".
     * Usa a regra do estabelecimento quando existir; senão, 24h.
     */
    public function horasAntecedenciaCancelamento(): int
    {
        $horas = (int) ($this->regrasAgendamentoConfig()['cancelamento_antecedencia_horas'] ?? 0);

        return $horas > 0 ? $horas : 24;
    }

    public function regrasAgendamentoConfig(): array
    {
        return array_merge([
            'antecedencia_minima_minutos' => 30,
            'antecedencia_maxima_dias' => 60,
            'buffer_entre_agendamentos_minutos' => 0,
            'permite_cliente_remarcar' => true,
            'permite_cliente_cancelar' => true,
            'politica_cancelamento' => null,
            'horas_alerta_sem_confirmacao' => 3,
            'minutos_oferta_lista_espera' => 30,
        ], $this->configuracoes['regras_agendamento'] ?? []);
    }

    /**
     * Quanto tempo a pessoa da lista de espera tem para dizer SIM a um horário
     * que vagou, antes de a oferta passar para a próxima (padrão 30 min).
     */
    public function minutosOfertaListaEspera(): int
    {
        $minutos = (int) ($this->regrasAgendamentoConfig()['minutos_oferta_lista_espera'] ?? 0);

        return $minutos > 0 ? min($minutos, 720) : 30;
    }

    /**
     * Se o cliente não responder ao pedido de confirmação até tantas horas
     * antes do horário, o painel avisa o dono (Regras da agenda; padrão 3h).
     */
    public function horasAlertaSemConfirmacao(): int
    {
        $horas = (int) ($this->regrasAgendamentoConfig()['horas_alerta_sem_confirmacao'] ?? 0);

        return $horas > 0 ? min($horas, 48) : 3;
    }

    /**
     * Preferências da camada de IA. Podem ser sobrescritas por tenant em
     * configuracoes.ai sem armazenar nenhuma chave de API no banco.
     */
    public function aiConfig(): array
    {
        $tenantConfig = $this->configuracoes['ai'] ?? [];
        $tenantConfig = is_array($tenantConfig) ? $tenantConfig : [];
        $fallbackProviders = $tenantConfig['fallback_providers'] ?? config('ai.fallback_providers', []);
        if (is_string($fallbackProviders)) {
            $fallbackProviders = array_map('trim', explode(',', $fallbackProviders));
        }
        $fallbackProviders = is_array($fallbackProviders) ? $fallbackProviders : [];

        return [
            // Provedor desconhecido (ex.: removido por LGPD) é ignorado: cai no Claude.
            'provider' => ProvedoresPermitidos::principal($tenantConfig['provider'] ?? config('ai.default_provider')),
            'fallback_providers' => ProvedoresPermitidos::filtrar($fallbackProviders),
            'models' => is_array($tenantConfig['models'] ?? null) ? $tenantConfig['models'] : [],
            'monthly_token_limit' => array_key_exists('monthly_token_limit', $tenantConfig)
                ? $tenantConfig['monthly_token_limit']
                : config('ai.limits.monthly_tokens'),
            'monthly_cost_limit_usd' => array_key_exists('monthly_cost_limit_usd', $tenantConfig)
                ? $tenantConfig['monthly_cost_limit_usd']
                : config('ai.limits.monthly_cost_usd'),
        ];
    }

    /**
     * Verifica se o momento informado está dentro do horário de atendimento
     * configurado. Sem horário configurado, considera-se sempre em atendimento.
     */
    public function emHorarioAtendimento(?Carbon $agora = null): bool
    {
        $horarios = $this->horario_atendimento;
        if (empty($horarios) || ! is_array($horarios)) {
            return true;
        }

        $agora = ($agora ?? Carbon::now())->copy()->setTimezone($this->resolvedTimezone());
        $dia = (int) $agora->format('w'); // 0=Dom .. 6=Sáb

        $config = $horarios[$dia] ?? $horarios[(string) $dia] ?? null;
        if (! is_array($config) || empty($config['ativo'])) {
            return false;
        }

        $abertura = $config['abertura'] ?? null;
        $fechamento = $config['fechamento'] ?? null;
        if (! $abertura || ! $fechamento) {
            return false;
        }

        $atual = $agora->format('H:i');

        return $atual >= $abertura && $atual < $fechamento;
    }

    /**
     * Texto legível do horário de atendimento (ex.: "Seg–Sex 08:00–18:00, Sáb 08:00–12:00"),
     * agrupando dias consecutivos com a mesma faixa. Retorna string vazia se nada configurado.
     */
    public function horarioAtendimentoTexto(): string
    {
        $horarios = $this->horario_atendimento;
        if (empty($horarios) || ! is_array($horarios)) {
            return '';
        }

        $grupos = [];
        for ($dia = 0; $dia <= 6; $dia++) {
            $config = $horarios[$dia] ?? $horarios[(string) $dia] ?? null;
            if (! is_array($config) || empty($config['ativo']) || empty($config['abertura']) || empty($config['fechamento'])) {
                continue;
            }

            $faixa = "{$config['abertura']}–{$config['fechamento']}";
            $ultimo = end($grupos) ?: null;

            if ($ultimo && $ultimo['faixa'] === $faixa && $ultimo['fim'] === $dia - 1) {
                $grupos[array_key_last($grupos)]['fim'] = $dia;
            } else {
                $grupos[] = ['inicio' => $dia, 'fim' => $dia, 'faixa' => $faixa];
            }
        }

        return collect($grupos)->map(function ($g) {
            $dias = $g['inicio'] === $g['fim']
                ? self::DIAS_SEMANA[$g['inicio']]
                : self::DIAS_SEMANA[$g['inicio']].'–'.self::DIAS_SEMANA[$g['fim']];

            return "{$dias} {$g['faixa']}";
        })->join(', ');
    }
}
