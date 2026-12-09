<?php

// app/Models/Cliente.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    /** Quem mudou a preferência de mensagens automáticas por último. */
    public const ALTERADO_PELO_CLIENTE = 'cliente';

    public const ALTERADO_PELA_EQUIPE = 'equipe';

    protected $fillable = [
        'tenant_id', 'nome', 'telefone', 'cpf', 'data_nascimento', 'observacoes',
        'mensagens_automaticas_desativadas_em', 'mensagens_automaticas_alteradas_em',
        'mensagens_automaticas_alteradas_por', 'reengajamento_enviado_em',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'data_nascimento' => 'date',
        'mensagens_automaticas_desativadas_em' => 'datetime',
        'mensagens_automaticas_alteradas_em' => 'datetime',
        'reengajamento_enviado_em' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function agendamentos(): HasMany
    {
        return $this->hasMany(Agendamento::class);
    }

    public function conversas(): HasMany
    {
        return $this->hasMany(Conversa::class);
    }

    /**
     * Falso quando o cliente respondeu SAIR (ou a equipe desligou no painel).
     * Para decidir um envio, use OutboundMessageService::podeEnviarAutomatica(),
     * que também considera o mesmo telefone gravado em outro formato.
     */
    public function aceitaMensagensAutomaticas(): bool
    {
        return $this->mensagens_automaticas_desativadas_em === null;
    }
}
