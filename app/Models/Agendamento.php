<?php

namespace App\Models;

use App\Jobs\ProcessarListaEsperaJob;
use App\Services\Push\PushService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Agendamento extends Model
{
    /** Origens de agendamentos marcados pelo bot no WhatsApp ('whatsapp' é o valor legado). */
    public const ORIGENS_BOT = ['bot', 'whatsapp'];

    protected $fillable = [
        'tenant_id', 'recurso_id', 'cliente_nome', 'cliente_telefone',
        'inicio', 'fim', 'status', 'origem', 'observacoes', 'valor_total', 'lembrete_enviado',
        // v2
        'cliente_id', 'profissional_id', 'servico_id', 'duracao_minutos', 'opcao_extra', 'data_hora',
        'deposit_status', 'deposit_amount', 'deposit_payment_id', 'deposit_payment_url',
        'calendar_event_id', 'confirmation_sent_at', 'confirmed_by_client_at', 'no_show', 'cancelado_em',
        'token_publico_hash',
        'recusado_pelo_cliente_em', 'alerta_sem_confirmacao_em',
        'serie_id', 'cliente_pacote_id',
    ];

    protected $hidden = ['token_publico_hash'];

    protected $casts = [
        'inicio' => 'datetime',
        'fim' => 'datetime',
        'data_hora' => 'datetime',
        'valor_total' => 'decimal:2',
        'lembrete_enviado' => 'boolean',
        'deposit_amount' => 'decimal:2',
        'confirmation_sent_at' => 'datetime',
        'confirmed_by_client_at' => 'datetime',
        'no_show' => 'boolean',
        'cancelado_em' => 'datetime',
        'recusado_pelo_cliente_em' => 'datetime',
        'alerta_sem_confirmacao_em' => 'datetime',
    ];

    /**
     * Guarda quando o agendamento foi cancelado, qualquer que seja o caminho
     * (painel, bot, edição manual do status). Ao voltar para um status ativo,
     * o registro do cancelamento deixa de valer.
     */
    protected static function booted(): void
    {
        static::saving(function (Agendamento $agendamento): void {
            if (! $agendamento->isDirty('status')) {
                return;
            }

            if ($agendamento->status === 'cancelado') {
                $agendamento->cancelado_em ??= now();
            } elseif ($agendamento->getOriginal('status') === 'cancelado') {
                $agendamento->cancelado_em = null;
            }
        });

        // Horário que vagou: a lista de espera é avisada, qualquer que seja o
        // caminho do cancelamento (painel, bot, cliente, página pública).
        static::saved(function (Agendamento $agendamento): void {
            if ($agendamento->status === 'cancelado' && $agendamento->wasChanged('status')) {
                ProcessarListaEsperaJob::dispatch($agendamento->id)->onQueue('messages')->afterCommit();
            }
        });

        // Avisos no celular da equipe: marcado, cancelado ou remarcado por
        // qualquer caminho. Quem fez a mudança no painel não recebe o aviso.
        static::saved(function (Agendamento $agendamento): void {
            if (self::$semAvisoNoCelular || $agendamento->origem === 'teste_ia' || ! PushService::configurado()) {
                return;
            }

            $push = app(PushService::class);
            $ativo = in_array($agendamento->status, ['agendado', 'confirmado'], true);

            if ($agendamento->wasRecentlyCreated && ! $agendamento->wasChanged()) {
                // Ocorrências geradas de um horário fixo não avisam uma a uma.
                if ($ativo && $agendamento->serie_id === null) {
                    $push->novoAgendamento($agendamento);
                }

                return;
            }

            if ($agendamento->status === 'cancelado' && $agendamento->wasChanged('status')) {
                $push->agendamentoCancelado($agendamento);
            } elseif ($ativo && ($agendamento->wasChanged('inicio') || $agendamento->wasChanged('data_hora'))) {
                $push->agendamentoRemarcado($agendamento);
            }
        });
    }

    private static bool $semAvisoNoCelular = false;

    /**
     * Executa sem avisar a equipe no celular (mudanças em lote, como cancelar
     * todas as ocorrências de um horário fixo de uma vez).
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public static function semAvisoNoCelular(callable $fn): mixed
    {
        $antes = self::$semAvisoNoCelular;
        self::$semAvisoNoCelular = true;
        try {
            return $fn();
        } finally {
            self::$semAvisoNoCelular = $antes;
        }
    }

    /**
     * Pedido de confirmação enviado (lembrete ou confirmação antecipada) e
     * ainda sem resposta do cliente. Não olha o horário: quem chama filtra os
     * futuros no fuso do estabelecimento (ver EnviarLembretesJob::inicioNoFuso).
     */
    public function scopeAguardandoConfirmacao(Builder $query): Builder
    {
        return $query
            ->whereIn('status', ['agendado', 'confirmado'])
            ->whereNull('confirmed_by_client_at')
            ->whereNull('recusado_pelo_cliente_em')
            ->where(fn (Builder $q) => $q
                ->where('lembrete_enviado', true)
                ->orWhereNotNull('confirmation_sent_at'));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function recurso(): BelongsTo
    {
        return $this->belongsTo(Recurso::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(Profissional::class);
    }

    public function servico(): BelongsTo
    {
        return $this->belongsTo(Servico::class);
    }

    public function avaliacao(): HasOne
    {
        return $this->hasOne(Avaliacao::class);
    }

    /** Pacote de sessões que pagou este atendimento. */
    public function clientePacote(): BelongsTo
    {
        return $this->belongsTo(ClientePacote::class);
    }

    /** Horário fixo do qual este agendamento é uma ocorrência. */
    public function serie(): BelongsTo
    {
        return $this->belongsTo(AgendamentoSerie::class, 'serie_id');
    }

    public function outboundMessages(): HasMany
    {
        return $this->hasMany(OutboundMessage::class);
    }

    /** Serviços do atendimento (combo), na ordem em que foram pedidos. */
    public function itensServico(): HasMany
    {
        return $this->hasMany(AgendamentoServico::class)->orderBy('ordem')->orderBy('id');
    }

    /** "Corte + Barba" para combos; o nome do serviço único nos demais casos. */
    public function descricaoServicos(): ?string
    {
        $itens = $this->relationLoaded('itensServico') ? $this->itensServico : $this->itensServico()->get();

        return $itens->isNotEmpty()
            ? $itens->pluck('nome')->join(' + ')
            : $this->servico?->nome;
    }

    /** "Usou 1 sessão do pacote 4 cortes (restam 3)" quando o atendimento saiu de um pacote. */
    public function resumoPacote(): ?string
    {
        $pacote = $this->cliente_pacote_id ? ClientePacote::find($this->cliente_pacote_id) : null;
        if (! $pacote) {
            return null;
        }
        $saldo = $pacote->saldo();

        return "Usou 1 sessão do pacote {$pacote->nome} (".($saldo === 1 ? 'resta 1' : "restam {$saldo}").').';
    }

    public function getServicosNomeAttribute(): ?string
    {
        return $this->descricaoServicos();
    }
}
