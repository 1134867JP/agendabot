<?php

namespace App\Models;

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
