<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Avaliacao extends Model
{
    protected $table = 'avaliacoes';

    protected $fillable = [
        'tenant_id', 'agendamento_id', 'cliente_id', 'profissional_id', 'telefone',
        'nota', 'pedida_em', 'respondida_em',
    ];

    protected $casts = [
        'nota' => 'integer',
        'pedida_em' => 'datetime',
        'respondida_em' => 'datetime',
    ];

    public function agendamento(): BelongsTo
    {
        return $this->belongsTo(Agendamento::class);
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(Profissional::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }
}
