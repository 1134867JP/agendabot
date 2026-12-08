<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Oferta de um horário cancelado a uma pessoa da lista de espera. Só uma
 * oferta `pendente` por vaga (índice parcial no banco).
 */
class ListaEsperaOferta extends Model
{
    public const PENDENTE = 'pendente';

    public const ACEITA = 'aceita';

    public const RECUSADA = 'recusada';

    public const EXPIRADA = 'expirada';

    /** O cliente disse SIM, mas o horário já tinha sido ocupado. */
    public const PERDIDA = 'perdida';

    /** Quem saiu das mensagens automáticas: pulado, nada foi enviado. */
    public const SEM_ENVIO = 'sem_envio';

    protected $table = 'lista_espera_ofertas';

    protected $fillable = [
        'tenant_id', 'lista_espera_id', 'agendamento_cancelado_id', 'profissional_id',
        'vaga_inicio', 'vaga_duracao_minutos', 'status', 'enviada_em', 'expira_em', 'respondida_em',
    ];

    protected $casts = [
        'enviada_em' => 'datetime',
        'expira_em' => 'datetime',
        'respondida_em' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function listaEspera(): BelongsTo
    {
        return $this->belongsTo(ListaEspera::class);
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(Profissional::class);
    }

    public function agendamentoCancelado(): BelongsTo
    {
        return $this->belongsTo(Agendamento::class, 'agendamento_cancelado_id');
    }

    /** Início da vaga no fuso do estabelecimento (a coluna guarda o horário de parede). */
    public function vagaInicio(Tenant $tenant): Carbon
    {
        return Carbon::parse(substr((string) $this->getRawOriginal('vaga_inicio'), 0, 19), $tenant->resolvedTimezone());
    }

    public function vagaFim(Tenant $tenant): Carbon
    {
        return $this->vagaInicio($tenant)->addMinutes($this->vaga_duracao_minutos);
    }

    public function venceu(): bool
    {
        return $this->expira_em === null || $this->expira_em->lte(now());
    }
}
