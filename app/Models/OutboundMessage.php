<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutboundMessage extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /** Não enviada porque o cliente pediu para não receber mensagens automáticas. */
    public const STATUS_SKIPPED = 'skipped';

    /**
     * Envios que ninguém da equipe escreveu nem respondem a uma mensagem do
     * cliente. Só saem para quem aceita mensagens automáticas (ver
     * OutboundMessageService::podeEnviarAutomatica). Um novo envio automático
     * (lista de espera, pesquisa, aniversário…) deve entrar nesta lista.
     */
    public const PROPOSITOS_AUTOMATICOS = [
        'appointment_reminder',
        'appointment_confirmation',
        'waitlist_offer',
        'reengagement',
        'review_request',
    ];

    protected $fillable = [
        'tenant_id', 'conversa_id', 'mensagem_id', 'agendamento_id',
        'telefone', 'conteudo', 'purpose', 'idempotency_key', 'status', 'provider_message_id',
        'attempts', 'last_error', 'locked_at', 'sent_at', 'failed_at',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'locked_at' => 'datetime',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public static function ehAutomatica(string $purpose): bool
    {
        return in_array($purpose, self::PROPOSITOS_AUTOMATICOS, true);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function conversa(): BelongsTo
    {
        return $this->belongsTo(Conversa::class);
    }

    public function mensagem(): BelongsTo
    {
        return $this->belongsTo(Mensagem::class);
    }

    public function agendamento(): BelongsTo
    {
        return $this->belongsTo(Agendamento::class);
    }
}
