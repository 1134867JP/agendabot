<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushSubscription extends Model
{
    protected $fillable = [
        'user_id', 'tenant_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'user_agent', 'ultimo_envio_em',
    ];

    protected $hidden = ['endpoint', 'p256dh', 'auth'];

    protected $casts = [
        'ultimo_envio_em' => 'datetime',
    ];

    public static function hashDoEndpoint(string $endpoint): string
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
