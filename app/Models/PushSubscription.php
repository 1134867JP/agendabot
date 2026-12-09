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

    /** Serviços de push dos navegadores (Chrome/Android, Firefox, Edge/Windows, Safari/iPhone). */
    public const SERVICOS_PERMITIDOS = ['fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'];

    /**
     * O servidor faz POST para o endpoint da inscrição: um endereço qualquer
     * viraria porta para a rede interna. Só os serviços de push dos navegadores.
     */
    public static function endpointPermitido(string $endpoint): bool
    {
        $partes = parse_url($endpoint);
        if (($partes['scheme'] ?? '') !== 'https' || empty($partes['host']) || isset($partes['port']) || isset($partes['user'])) {
            return false;
        }

        $host = strtolower($partes['host']);
        foreach (self::SERVICOS_PERMITIDOS as $dominio) {
            if ($host === $dominio || str_ends_with($host, '.'.$dominio)) {
                return true;
            }
        }

        return false;
    }
}
