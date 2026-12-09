<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErroFrontend extends Model
{
    protected $table = 'erros_frontend';

    protected $fillable = [
        'fingerprint', 'origem', 'mensagem', 'stack', 'componente_stack', 'url', 'user_agent',
        'tenant_id', 'user_id', 'ocorrencias', 'primeira_em', 'ultima_em', 'resolvido_em',
    ];

    protected $casts = [
        'ocorrencias' => 'integer',
        'primeira_em' => 'datetime',
        'ultima_em' => 'datetime',
        'resolvido_em' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
