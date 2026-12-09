<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pacote extends Model
{
    protected $fillable = ['tenant_id', 'servico_id', 'nome', 'sessoes', 'valor', 'validade_dias', 'ativo'];

    protected $casts = [
        'sessoes' => 'integer',
        'valor' => 'float',
        'validade_dias' => 'integer',
        'ativo' => 'boolean',
    ];

    public function servico(): BelongsTo
    {
        return $this->belongsTo(Servico::class);
    }
}
