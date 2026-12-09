<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Navegador ou celular em que alguém da equipe ativou as notificações do painel. */
class PushInscricao extends Model
{
    protected $table = 'push_inscricoes';

    protected $fillable = ['user_id', 'tenant_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'dispositivo', 'ultimo_envio_em'];

    protected $hidden = ['p256dh', 'auth'];

    protected $casts = [
        'ultimo_envio_em' => 'datetime',
    ];

    public static function hashDo(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
