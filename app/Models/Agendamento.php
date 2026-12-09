<?php

namespace App\Models;

use App\Jobs\NotificarEquipePushJob;
use App\Jobs\ProcessarListaEsperaJob;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

        static::created(fn (Agendamento $agendamento) => $agendamento->avisarEquipeNoCelular(true));
        static::updated(fn (Agendamento $agendamento) => $agendamento->avisarEquipeNoCelular(false));
    }

    /**
     * Notificação push para a equipe: horário novo, cancelado ou remarcado,
     * qualquer que seja o caminho (bot, página pública, painel).
     */
    private function avisarEquipeNoCelular(bool $criado): void
    {
        if ($this->origem === 'teste_ia' || ! config('services.webpush.public_key')) {
            return;
        }

        $ativo = in_array($this->status, ['agendado', 'confirmado'], true);

        $evento = match (true) {
            $criado => $ativo ? NotificarEquipePushJob::NOVO : null,
            $this->status === 'cancelado' && $this->wasChanged('status') => NotificarEquipePushJob::CANCELADO,
            $ativo && ($this->wasChanged('data_hora') || $this->wasChanged('inicio')) => NotificarEquipePushJob::REMARCADO,
            default => null,
        };

        if ($evento) {
            NotificarEquipePushJob::dispatch($this->id, $evento, auth()->id())
                ->onQueue('notifications')
                ->afterCommit();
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

    public function getServicosNomeAttribute(): ?string
    {
        return $this->descricaoServicos();
    }
}
